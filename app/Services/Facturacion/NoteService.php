<?php

namespace App\Services\Facturacion;

use App\DTO\FacturaData;
use App\Enums\ProcessingCheckpoint;
use App\Exceptions\ClassifiedSubmissionException;
use App\Models\Empresa;
use App\Models\McrDocument;
use App\Services\Documents\ProcessingResult;
use App\Services\Documents\SubmissionCheckpoint;
use App\Services\Sunat\GreenterService;
use App\Support\AmountInWords;
use App\Support\ArtifactPath;
use App\Support\DecimalAmount;
use Greenter\Model\Client\Client;
use Greenter\Model\Response\BillResult;
use Greenter\Model\Sale\Legend;
use Greenter\Model\Sale\Note;
use Greenter\Model\Sale\SaleDetail;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

class NoteService
{
    public function __construct(
        private GreenterService $greenter,
        private InvoicePdfService $pdf,
        private SubmissionCheckpoint $checkpoint,
        private FiscalCompanyFactory $fiscalCompany,
        private SignedXmlDigestValue $signedXmlDigestValue,
    ) {}

    public function emitPersisted(McrDocument $document, array $payload): BillResult
    {
        $company = Empresa::findOrFail($document->McrCompanyConfigID);
        if (! $company->McrIsActive || ! $company->SecStatus
            || $company->McrEnvironment !== (config('sunat.production') ? 'production' : 'beta')) {
            throw new \RuntimeException('Document company is not active in this worker environment.');
        }
        $data = FacturaData::fromArray($payload);
        $data->serie = $document->McrSeriesCode;
        $data->correlativo = (string) $document->McrCorrelative;
        $note = $this->map($data, $payload['reference'], $company, DecimalAmount::add($payload['mtoOperGravada'] ?? 0, $payload['mtoOperExonerada'] ?? 0, $payload['mtoOperInafecta'] ?? 0, $payload['mtoOperExportacion'] ?? 0, $payload['mtoIGV'] ?? 0), $payload['mtoTotal'], $document->McrEstablishmentSnapshot);
        $this->checkpoint->forDocument($document->getKey(), ProcessingCheckpoint::XmlGenerated);
        $disk = Storage::disk('local');
        $xmlPath = ArtifactPath::xml($company->McrRuc, $data->fechaEmision, $data->tipoDoc, $data->serie, $data->correlativo);
        $xml = $disk->exists($xmlPath) ? $disk->get($xmlPath) : $this->greenter->getXml($note, $company);
        if ($xml === '' || (! $disk->exists($xmlPath) && ! $disk->put($xmlPath, $xml))) {
            throw new \RuntimeException('Could not persist signed XML.');
        }
        $digestValue = $this->signedXmlDigestValue->extract($xml);
        $document->update(['McrXmlPath' => $xmlPath, 'McrDigestValue' => $digestValue]);
        $this->checkpoint->forDocument($document->getKey(), ProcessingCheckpoint::XmlSigned);
        $this->checkpoint->forDocument($document->getKey(), ProcessingCheckpoint::SubmissionStarted, true);
        try {
            $result = $this->greenter->sendSignedXml(Note::class, $note->getName(), $xml, $company);
        } catch (\Throwable $exception) {
            throw ClassifiedSubmissionException::ambiguous(ProcessingCheckpoint::SubmissionStarted, $exception);
        }
        $this->checkpoint->forDocument($document->getKey(), ProcessingCheckpoint::RemoteResponseReceived);
        $document->update(['McrProcessingResult' => json_encode(ProcessingResult::fromBillResult($result)->toArray(), JSON_THROW_ON_ERROR)]);
        $this->checkpoint->forDocument($document->getKey(), ProcessingCheckpoint::RemoteResultPersisted);

        try {
            if ($result->getCdrZip()) {
                $cdrPath = ArtifactPath::cdr($company->McrRuc, $data->fechaEmision, $data->tipoDoc, $data->serie, $data->correlativo);
                if (! $disk->exists($cdrPath) && ! $disk->put($cdrPath, $result->getCdrZip())) {
                    throw new \RuntimeException('Could not persist CDR.');
                }
                $document->update(['McrCdrPath' => $cdrPath]);
            }
            if ($result->isSuccess() && $result->getCdrResponse()?->isAccepted()) {
                $pdfPath = ArtifactPath::pdf($company->McrRuc, $data->fechaEmision, $data->tipoDoc, $data->serie, $data->correlativo);
                $pdf = $this->pdf->generate($note, $pdfPath, $digestValue, $data->observaciones);
                $document->update([
                    'McrPdfPath' => $pdf['path'],
                ]);
            }
            $this->checkpoint->forDocument($document->getKey(), ProcessingCheckpoint::ArtifactsGenerated);
        } catch (\Throwable $exception) {
            $document->update(['McrArtifactError' => 'Artifact generation or registration failed; rebuild locally without resending to SUNAT.']);
            Log::error('document.artifact.failed', ['document_id' => $document->getKey(), 'exception_type' => get_class($exception)]);
        }

        return $result;
    }

    public function recoverArtifacts(McrDocument $document, array $payload): void
    {
        $company = Empresa::findOrFail($document->McrCompanyConfigID);
        $data = FacturaData::fromArray($payload);
        $data->serie = $document->McrSeriesCode;
        $data->correlativo = (string) $document->McrCorrelative;
        $note = $this->map($data, $payload['reference'], $company, DecimalAmount::add($payload['mtoOperGravada'] ?? 0, $payload['mtoOperExonerada'] ?? 0, $payload['mtoOperInafecta'] ?? 0, $payload['mtoOperExportacion'] ?? 0, $payload['mtoIGV'] ?? 0), $payload['mtoTotal'], $document->McrEstablishmentSnapshot);
        $pdfPath = ArtifactPath::pdf($company->McrRuc, $data->fechaEmision, $data->tipoDoc, $data->serie, $data->correlativo);
        $digestValue = $document->McrDigestValue ?? $this->signedXmlDigestValue->extractFromStorage($document->McrXmlPath);
        $pdf = $this->pdf->generate($note, $pdfPath, $digestValue, $data->observaciones);
        $document->update(['McrPdfPath' => $pdf['path']]);
    }

    public function map(FacturaData $data, array $reference, Empresa $companyConfig, string $subTotal, string|int $totalText, ?array $establishmentSnapshot = null): Note
    {
        $client = (new Client)->setTipoDoc($data->clientTipoDoc)->setNumDoc($data->clientNumDoc)->setRznSocial($data->clientRznSocial);
        $company = $this->fiscalCompany->make($companyConfig, $establishmentSnapshot);
        $rate = $data->igvRate ?? $companyConfig->effectiveTaxRate();
        $note = (new Note)->setUblVersion('2.1')->setTipoDoc($data->tipoDoc)->setSerie($data->serie)
            ->setCorrelativo($data->correlativo)->setFechaEmision(new \DateTime($data->fechaEmision))
            ->setTipoMoneda($data->tipoMoneda)->setCompany($company)->setClient($client)
            ->setTipDocAfectado($reference['document_type'])->setNumDocfectado($reference['series'].'-'.$reference['correlative'])
            ->setCodMotivo($reference['reason_code'])->setDesMotivo($reference['reason'])
            ->setMtoIGV($data->mtoIGV)->setTotalImpuestos($data->mtoIGV)
            ->setValorVenta(round($data->mtoOperGravada + $data->mtoOperExonerada + $data->mtoOperInafecta + $data->mtoOperExportacion, 2))
            ->setSubTotal((float) $subTotal)->setMtoImpVenta($data->mtoTotal);
        if ($data->mtoOperGravada > 0) {
            $note->setMtoOperGravadas($data->mtoOperGravada);
        }
        if ($data->mtoOperExonerada > 0) {
            $note->setMtoOperExoneradas($data->mtoOperExonerada);
        }
        if ($data->mtoOperInafecta > 0) {
            $note->setMtoOperInafectas($data->mtoOperInafecta);
        }
        if ($data->mtoOperExportacion > 0) {
            $note->setMtoOperExportacion($data->mtoOperExportacion);
        }
        $defaultAffectation = $data->tipoOperacion === '0200' ? '40' : '10';
        $details = array_map(function (array $item) use ($rate, $defaultAffectation): SaleDetail {
            $affectation = (string) ($item['tipAfeIgv'] ?? $defaultAffectation);

            return (new SaleDetail)
                ->setCodProducto($item['codigo'] ?? 'P001')->setUnidad($item['unidad'] ?? 'NIU')->setCantidad($item['cantidad'])
                ->setDescripcion($item['descripcion'])->setMtoBaseIgv($item['mtoBaseIgv'])
                ->setPorcentajeIgv($affectation === '10' ? $rate : 0.0)
                ->setIgv($item['igv'])->setTotalImpuestos($item['igv'])->setTipAfeIgv($affectation)
                ->setMtoValorVenta($item['mtoValorVenta'])->setMtoValorUnitario($item['mtoValorUnitario'])
                ->setMtoPrecioUnitario($item['mtoPrecioUnitario']);
        }, $data->items);
        $note->setDetails($details)->setLegends([(new Legend)->setCode('1000')->setValue(AmountInWords::format($totalText, $data->tipoMoneda))]);

        return $note;
    }
}
