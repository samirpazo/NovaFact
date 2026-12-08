<?php

namespace App\Services\Facturacion;

use App\DTO\FacturaData;
use App\Enums\ProcessingCheckpoint;
use App\Exceptions\ClassifiedSubmissionException;
use App\Services\Documents\SubmissionCheckpoint;
use App\Services\Sunat\GreenterService;
use App\Support\AmountInWords;
use App\Support\ArtifactPath;
use Greenter\Model\Client\Client;
use Greenter\Model\Response\BillResult;
use Greenter\Model\Sale\Invoice;
use Greenter\Model\Sale\Legend;
use Greenter\Model\Sale\SaleDetail;

class FacturaService
{
    public function __construct(
        protected GreenterService $greenterService,
        protected InvoicePdfService $invoicePdfService,
        protected SubmissionCheckpoint $checkpoint,
        protected FiscalCompanyFactory $fiscalCompany,
        protected SignedXmlDigestValue $signedXmlDigestValue,
    ) {}

    /** Process a reserved document without ever allocating another number. */
    public function emitPersisted(\App\Models\McrDocument $document, FacturaData $data): BillResult
    {
        $company = \App\Models\Empresa::findOrFail($document->McrCompanyConfigID);
        if (! $company->McrIsActive || ! $company->SecStatus ||
            $company->McrEnvironment !== (config('sunat.production') ? 'production' : 'beta')) {
            throw new \RuntimeException('Document company is not active in this worker environment.');
        }
        $data->serie = $document->McrSeriesCode;
        $data->correlativo = (string) $document->McrCorrelative;
        $invoice = $this->mapToInvoice($data, $company, $document->McrEstablishmentSnapshot);
        $this->checkpoint->forDocument($document->getKey(), ProcessingCheckpoint::XmlGenerated);
        $disk = \Illuminate\Support\Facades\Storage::disk('local');
        $xmlPath = ArtifactPath::xml($company->McrRuc, $data->fechaEmision, $data->tipoDoc, $data->serie, $data->correlativo);
        if ($disk->exists($xmlPath)) {
            $xml = $disk->get($xmlPath);
        } else {
            $xml = $this->greenterService->getXml($invoice, $company);
            if ($xml === '' || ! $disk->put($xmlPath, $xml)) {
                throw new \RuntimeException('Could not persist signed XML.');
            }
        }
        $digestValue = $this->signedXmlDigestValue->extract($xml);
        $document->update(['McrXmlPath' => $xmlPath, 'McrDigestValue' => $digestValue]);
        $this->checkpoint->forDocument($document->getKey(), ProcessingCheckpoint::XmlSigned);
        // Send exactly the signed bytes that were persisted, without signing twice.
        $this->checkpoint->forDocument($document->getKey(), ProcessingCheckpoint::SubmissionStarted, true);
        try {
            $result = $this->greenterService->sendSignedXml(Invoice::class, $invoice->getName(), $xml, $company);
        } catch (\Throwable $exception) {
            throw ClassifiedSubmissionException::ambiguous(ProcessingCheckpoint::SubmissionStarted, $exception);
        }
        $this->checkpoint->forDocument($document->getKey(), ProcessingCheckpoint::RemoteResponseReceived);

        // Durable response checkpoint precedes slow/local artifact work. A worker
        // timeout during PDF generation must preserve the known fiscal outcome.
        $document->update(['McrProcessingResult' => json_encode(\App\Services\Documents\ProcessingResult::fromBillResult($result)->toArray(), JSON_THROW_ON_ERROR)]);
        $this->checkpoint->forDocument($document->getKey(), ProcessingCheckpoint::RemoteResultPersisted);

        // A PDF generation failure after SUNAT answered must never trigger a resend.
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
                $pdf = $this->invoicePdfService->generate($invoice, $pdfPath, $digestValue, $data->observaciones);
                $document->update(['McrPdfPath' => $pdf['path']]);
            }
            $this->checkpoint->forDocument($document->getKey(), ProcessingCheckpoint::ArtifactsGenerated);
        } catch (\Throwable $e) {
            $document->update(['McrArtifactError' => 'Artifact generation or registration failed; rebuild locally without resending to SUNAT.']);
            \Illuminate\Support\Facades\Log::error('document.artifact.failed', [
                'document_id' => $document->getKey(), 'exception_type' => get_class($e),
            ]);
        }

        return $result;
    }

    public function recoverArtifacts(\App\Models\McrDocument $document, FacturaData $data): void
    {
        $company = \App\Models\Empresa::findOrFail($document->McrCompanyConfigID);
        $data->serie = $document->McrSeriesCode;
        $data->correlativo = (string) $document->McrCorrelative;
        $invoice = $this->mapToInvoice($data, $company, $document->McrEstablishmentSnapshot);
        $pdfPath = ArtifactPath::pdf($company->McrRuc, $data->fechaEmision, $data->tipoDoc, $data->serie, $data->correlativo);
        $digestValue = $document->McrDigestValue ?? $this->signedXmlDigestValue->extractFromStorage($document->McrXmlPath);
        $pdf = $this->invoicePdfService->generate($invoice, $pdfPath, $digestValue, $data->observaciones);
        $document->update(['McrPdfPath' => $pdf['path']]);
    }

    protected function mapToInvoice(FacturaData $data, \App\Models\Empresa $companyConfig, ?array $establishmentSnapshot = null): Invoice
    {
        $client = (new Client)
            ->setTipoDoc($data->clientTipoDoc)
            ->setNumDoc($data->clientNumDoc)
            ->setRznSocial($data->clientRznSocial);

        $empresaActual = $companyConfig;
        // La tasa debe salir de la configuración tributaria de la empresa. Usar
        // una tasa fija aquí desincroniza el XML cuando la operación (por ejemplo
        // en Beta) está configurada con una tasa distinta al 18% estándar.
        $igvRate = $data->igvRate ?? $empresaActual->effectiveTaxRate();
        $company = $this->fiscalCompany->make($empresaActual, $establishmentSnapshot);

        $valorVenta = round($data->mtoOperGravada + $data->mtoOperExonerada + $data->mtoOperInafecta + $data->mtoOperExportacion, 2);
        $subTotal = round($valorVenta + $data->mtoIGV, 2);

        $invoice = (new \Greenter\Model\Sale\Invoice)
            ->setUblVersion('2.1')
            ->setTipoOperacion($data->tipoOperacion ?: '0101')
            ->setTipoDoc($data->tipoDoc)
            ->setSerie($data->serie)
            ->setCorrelativo($data->correlativo)
            ->setFechaEmision(new \DateTime($data->fechaEmision))
            ->setTipoMoneda($data->tipoMoneda)
            ->setCompany($company)
            ->setClient($client)
            ->setMtoIGV($data->mtoIGV)
            ->setTotalImpuestos($data->mtoIGV)
            ->setValorVenta($valorVenta)
            ->setSubTotal($subTotal);

        if ($data->mtoOperGravada > 0) {
            $invoice->setMtoOperGravadas($data->mtoOperGravada);
        }
        if ($data->mtoOperExonerada > 0) {
            $invoice->setMtoOperExoneradas($data->mtoOperExonerada);
        }
        if ($data->mtoOperInafecta > 0) {
            $invoice->setMtoOperInafectas($data->mtoOperInafecta);
        }
        if ($data->mtoOperExportacion > 0) {
            $invoice->setMtoOperExportacion($data->mtoOperExportacion);
        }
        if ($data->mtoOperGratuita > 0) {
            $invoice->setMtoOperGratuitas($data->mtoOperGratuita);
        }

        if (($data->formaPago['tipo'] ?? 'Contado') === 'Credito') {
            $creditAmount = isset($data->formaPago['monto'])
                ? (float) $data->formaPago['monto']
                : round($data->mtoTotal - (float) ($data->detraccion['mount'] ?? 0), 2);
            $invoice->setFormaPago(new \Greenter\Model\Sale\FormaPagos\FormaPagoCredito($creditAmount, $data->tipoMoneda));
            $cuotas = array_map(fn (array $c) => (new \Greenter\Model\Sale\Cuota)
                ->setMoneda($data->tipoMoneda)
                ->setMonto((float) $c['monto'])
                ->setFechaPago(new \DateTime($c['fechaPago'])), $data->formaPago['cuotas'] ?? []);
            if ($cuotas !== []) {
                $invoice->setCuotas($cuotas);
            }
        } else {
            $invoice->setFormaPago(new \Greenter\Model\Sale\FormaPagos\FormaPagoContado);
        }

        if ($data->detraccion) {
            $invoice->setDetraccion((new \Greenter\Model\Sale\Detraction)
                ->setCodBienDetraccion((string) $data->detraccion['codBienDetraccion'])
                ->setCodMedioPago((string) ($data->detraccion['codMedioPago'] ?? '001'))
                ->setCtaBanco((string) $data->detraccion['ctaBanco'])
                ->setPercent((float) $data->detraccion['percent'])
                ->setMount((float) $data->detraccion['mount']));
        }

        // Manejo Exclusivo de Anticipos
        if ($data->mtoTotalAnticipos > 0) {
            $invoice->setTotalAnticipos($data->mtoTotalAnticipos);
        }

        // Manejo Exclusivo de Descuentos Globales
        if ($data->sumDsctoGlobal > 0) {
            $invoice->setSumDsctoGlobal($data->sumDsctoGlobal);
        }

        // El Monto Total se le Restan los Anticipos en UBL 2.1
        $invoice->setMtoImpVenta($data->mtoTotal);

        // Guías relacionadas
        if (! empty($data->guias)) {
            $relatedDocs = [];
            foreach ($data->guias as $g) {
                $relatedDocs[] = (new \Greenter\Model\Sale\Document)
                    ->setTipoDoc($g['tipoDoc'])
                    ->setNroDoc($g['nroDoc']);
            }
            $invoice->setGuias($relatedDocs);
        }

        // Facturas de Anticipo relacionadas
        if (! empty($data->anticipos)) {
            $relatedPrepayments = [];
            foreach ($data->anticipos as $anticipo) {
                // Si el anticipo tiene base reportamos el Descuento Global
                if (isset($anticipo['montoBase'])) {
                    $descuentoGlobal = (new \Greenter\Model\Sale\Charge)
                        ->setCodTipo('04')
                        ->setFactor(1.00)
                        ->setMontoBase($anticipo['montoBase'])
                        ->setMonto($anticipo['montoBase']);

                    $descuentos = $invoice->getDescuentos() ?? [];
                    $descuentos[] = $descuentoGlobal;
                    $invoice->setDescuentos($descuentos);
                }

                $relatedPrepayments[] = (new \Greenter\Model\Sale\Prepayment)
                    ->setTipoDocRel($anticipo['tipoDocRel'])
                    ->setNroDocRel($anticipo['nroDocRel'])
                    ->setTotal($anticipo['total']);
            }
            $invoice->setAnticipos($relatedPrepayments);
        }

        $defaultAffectation = $data->tipoOperacion === '0200' ? '40' : '10';
        $details = [];
        foreach ($data->items as $item) {
            $affectation = (string) ($item['tipAfeIgv'] ?? $defaultAffectation);
            $lineRate = $affectation === '10' ? $igvRate : 0.0;
            $details[] = (new SaleDetail)
                ->setCodProducto($item['codigo'] ?? 'P001')
                ->setUnidad($item['unidad'] ?? 'NIU')
                ->setCantidad($item['cantidad'])
                ->setDescripcion($item['descripcion'])
                ->setMtoBaseIgv($item['mtoBaseIgv'])
                ->setPorcentajeIgv($lineRate)
                ->setIgv($item['igv'])
                ->setTotalImpuestos($item['igv'])
                ->setTipAfeIgv($affectation)
                ->setMtoValorVenta($item['mtoValorVenta'])
                ->setMtoValorUnitario($item['mtoValorUnitario'])
                ->setMtoPrecioUnitario($item['mtoPrecioUnitario']);
        }

        $legends = [
            (new Legend)
                ->setCode('1000')
                ->setValue(AmountInWords::format($data->mtoTotal, $data->tipoMoneda)),
        ];
        if ($data->detraccion) {
            $legends[] = (new Legend)->setCode('2006')->setValue('OPERACIÓN SUJETA A DETRACCIÓN');
        }
        if ($data->mtoTotal <= 0 && $data->mtoOperGratuita > 0) {
            $legends[] = (new Legend)->setCode('1002')->setValue('TRANSFERENCIA GRATUITA DE UN BIEN Y/O SERVICIO PRESTADO GRATUITAMENTE');
        }

        $invoice->setDetails($details)->setLegends($legends);

        return $invoice;
    }
}
