<?php

namespace App\Http\Requests;

use App\Enums\DocumentType;
use App\Services\Auth\ApiScope;
use App\Support\DecimalAmount;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreFacturaRequest extends FormRequest
{
    private const FREE_AFFECTATION_CODES = ['11', '12', '13', '14', '15', '16', '17', '21', '31', '32', '33', '34', '35', '36'];

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'tipoDoc' => ['required', Rule::in([
                DocumentType::Invoice->value,
                DocumentType::Receipt->value,
                DocumentType::CreditNote->value,
                DocumentType::DebitNote->value,
            ])],
            'tipoOperacion' => ['nullable', 'in:0101,0200,1001'],
            'external_reference' => ['nullable', 'string', 'max:150', 'regex:/^[A-Za-z0-9._:\/-]+$/'],
            'establishment' => ['nullable', 'string', 'max:100', 'regex:/^[A-Za-z0-9._:-]+$/'],
            'serie' => ['nullable', 'regex:/^[FB][A-Z0-9]{3}$/'],
            'correlativo' => ['nullable', 'integer', 'min:1', 'max:99999999'],
            'fechaEmision' => ['required', 'date'],
            'tipoMoneda' => ['required', 'in:PEN,USD,EUR,GBP'],
            'clientTipoDoc' => ['required', 'in:0,1,4,6,7,A'],
            'clientNumDoc' => ['required', 'string', 'max:20'],
            'clientRznSocial' => ['required', 'string', 'max:250'],
            'mtoOperGravada' => ['nullable', 'numeric', 'min:0'],
            'mtoOperExonerada' => ['nullable', 'numeric', 'min:0'],
            'mtoOperInafecta' => ['nullable', 'numeric', 'min:0'],
            'mtoOperExportacion' => ['nullable', 'numeric', 'min:0'],
            'mtoOperGratuita' => ['nullable', 'numeric', 'min:0'],
            'mtoIGV' => ['nullable', 'numeric', 'min:0'],
            'mtoTotal' => ['required', 'numeric', 'min:0'],
            'igvRate' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'observaciones' => ['nullable', 'string', 'max:1000'],
            'guias' => ['nullable', 'array'],
            'guias.*.tipoDoc' => ['required', 'in:09,31'],
            'guias.*.nroDoc' => ['required', 'string', 'max:30'],
            'anticipos' => ['nullable', 'array'],
            'anticipos.*.tipoDocRel' => ['required', 'in:02,03'],
            'anticipos.*.nroDocRel' => ['required', 'string', 'max:30'],
            'anticipos.*.total' => ['required', 'numeric', 'gt:0'],
            'anticipos.*.montoBase' => ['nullable', 'numeric', 'min:0'],
            'mtoTotalAnticipos' => ['nullable', 'numeric', 'min:0'],
            'sumDsctoGlobal' => ['nullable', 'numeric', 'min:0'],
            'formaPago' => ['nullable', 'array'],
            'formaPago.tipo' => ['required_with:formaPago', 'in:Contado,Credito'],
            'formaPago.monto' => ['nullable', 'numeric', 'gt:0'],
            'formaPago.cuotas' => ['required_if:formaPago.tipo,Credito', 'array', 'min:1'],
            'formaPago.cuotas.*.monto' => ['required', 'numeric', 'gt:0'],
            'formaPago.cuotas.*.fechaPago' => ['required', 'date_format:Y-m-d'],
            'detraccion' => ['required_if:tipoOperacion,1001', 'nullable', 'array'],
            'detraccion.codBienDetraccion' => ['required_with:detraccion', 'string', 'max:5'],
            'detraccion.codMedioPago' => ['nullable', 'string', 'max:5'],
            'detraccion.ctaBanco' => ['required_with:detraccion', 'string', 'max:50'],
            'detraccion.percent' => ['required_with:detraccion', 'numeric', 'gt:0', 'max:100'],
            'detraccion.mount' => ['required_with:detraccion', 'numeric', 'gt:0'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.codigo' => ['nullable', 'string', 'max:100'],
            'items.*.descripcion' => ['required', 'string', 'max:500'],
            'items.*.unidad' => ['nullable', 'string', 'min:2', 'max:5'],
            'items.*.tipAfeIgv' => ['nullable', 'in:10,11,12,13,14,15,16,17,20,21,30,31,32,33,34,35,36,40'],
            'items.*.cantidad' => ['required', 'numeric', 'gt:0'],
            'items.*.mtoBaseIgv' => ['required', 'numeric', 'min:0'],
            'items.*.igv' => ['required', 'numeric', 'min:0'],
            'items.*.mtoValorUnitario' => ['required', 'numeric', 'min:0'],
            'items.*.mtoValorVenta' => ['required', 'numeric', 'min:0'],
            'items.*.mtoPrecioUnitario' => ['required', 'numeric', 'min:0'],
            'reference' => ['required_if:tipoDoc,07,08', 'array'],
            'reference.kind' => ['required_if:tipoDoc,07,08', 'in:internal,external'],
            'reference.document_id' => ['nullable', 'integer', 'min:1', 'required_if:reference.kind,internal'],
            'reference.document_type' => ['nullable', 'in:01,03', 'required_if:reference.kind,external'],
            'reference.series' => ['nullable', 'regex:/^[FB][A-Z0-9]{3}$/', 'required_if:reference.kind,external'],
            'reference.correlative' => ['nullable', 'integer', 'min:1', 'max:99999999', 'required_if:reference.kind,external'],
            'reference.issue_date' => ['nullable', 'date', 'required_if:reference.kind,external'],
            'reference.currency' => ['nullable', 'in:PEN,USD,EUR,GBP', 'required_if:reference.kind,external'],
            'reference.customer_document_type' => ['nullable', 'in:0,1,4,6,7,A', 'required_if:reference.kind,external'],
            'reference.customer_document_number' => ['nullable', 'string', 'max:20', 'required_if:reference.kind,external'],
            'reference.reason_code' => ['required_if:tipoDoc,07,08', 'string', 'size:2'],
            'reference.reason' => ['nullable', 'string', 'max:500'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $v): void {
            $d = $this->validated();
            if (! $d) {
                return;
            }
            $tipoOperacion = (string) ($d['tipoOperacion'] ?? '0101');
            $isExport = $tipoOperacion === '0200';
            $affectedType = $d['reference']['document_type'] ?? null;

            if (($d['tipoDoc'] ?? null) === DocumentType::Invoice->value) {
                $allowedClientTypes = $isExport ? ['0', '4', '6', '7'] : ['6'];
                if (! in_array($d['clientTipoDoc'] ?? null, $allowedClientTypes, true)) {
                    $v->errors()->add(
                        'clientTipoDoc',
                        $isExport
                            ? 'La factura de exportación requiere documento de cliente válido (0, 4, 6 o 7).'
                            : 'La factura requiere cliente con RUC (tipo 6).'
                    );
                }
            }
            if (($d['tipoDoc'] ?? null) === DocumentType::Receipt->value && ($d['clientTipoDoc'] ?? null) === '6') {
                $v->errors()->add('clientTipoDoc', 'La boleta no debe emitirse con RUC como documento del cliente.');
            }
            if (DocumentType::tryFrom($d['tipoDoc'] ?? '')?->isNote() && $affectedType === DocumentType::Invoice->value && ! $isExport && ($d['clientTipoDoc'] ?? null) !== '6') {
                $v->errors()->add('clientTipoDoc', 'Una nota sobre factura requiere adquirente con RUC.');
            }
            if (! isset($d['items'])) {
                return;
            }

            $scope = $this->attributes->get(ApiScope::class);
            $defaultRate = $scope instanceof ApiScope ? $scope->company->effectiveTaxRate() : 18.0;
            $defaultAffectation = $isExport ? '40' : '10';

            if (DocumentType::tryFrom($d['tipoDoc'] ?? '')?->isNote()) {
                $this->validateNoteAmounts($v, $d, $defaultRate, $defaultAffectation);

                return;
            }

            $this->validateSalesAmounts($v, $d, $defaultRate, $defaultAffectation);
            $this->validatePaymentTerms($v, $d);
        });
    }

    private function validateNoteAmounts(Validator $v, array $d, float $defaultRate, string $defaultAffectation): void
    {
        try {
            $gravada = 0;
            $exonerada = 0;
            $inafecta = 0;
            $exportacion = 0;
            $igv = 0;
            $rate = $d['igvRate'] ?? rtrim(rtrim(number_format($defaultRate, 4, '.', ''), '0'), '.');

            foreach ($d['items'] as $index => $item) {
                $affectation = (string) ($item['tipAfeIgv'] ?? $defaultAffectation);
                $lineBase = DecimalAmount::minorUnits($item['mtoBaseIgv']);
                $lineIgv = DecimalAmount::minorUnits($item['igv']);

                if ($affectation === '10') {
                    if (DecimalAmount::percentageMinorUnits($item['mtoBaseIgv'], $rate) !== $lineIgv) {
                        $v->errors()->add("items.$index.igv", 'El IGV de la línea no coincide con su base y tasa.');
                    }
                    $gravada += $lineBase;
                    $igv += $lineIgv;
                } elseif ($affectation === '20') {
                    if ($lineIgv !== 0) {
                        $v->errors()->add("items.$index.igv", 'Una línea exonerada debe tener IGV igual a 0.');
                    }
                    $exonerada += $lineBase;
                } elseif ($affectation === '30') {
                    if ($lineIgv !== 0) {
                        $v->errors()->add("items.$index.igv", 'Una línea inafecta debe tener IGV igual a 0.');
                    }
                    $inafecta += $lineBase;
                } elseif ($affectation === '40') {
                    if ($lineIgv !== 0) {
                        $v->errors()->add("items.$index.igv", 'Una línea de exportación debe tener IGV igual a 0.');
                    }
                    $exportacion += $lineBase;
                }

                DecimalAmount::normalize($item['cantidad'], 6);
                DecimalAmount::normalize($item['mtoValorUnitario'], 6);
                DecimalAmount::normalize($item['mtoPrecioUnitario'], 6);
            }

            if ($gravada !== DecimalAmount::minorUnits($d['mtoOperGravada'] ?? 0)) {
                $v->errors()->add('mtoOperGravada', 'No coincide exactamente con la suma de bases del detalle.');
            }
            if ($exonerada !== DecimalAmount::minorUnits($d['mtoOperExonerada'] ?? 0)) {
                $v->errors()->add('mtoOperExonerada', 'No coincide exactamente con la suma exonerada del detalle.');
            }
            if ($inafecta !== DecimalAmount::minorUnits($d['mtoOperInafecta'] ?? 0)) {
                $v->errors()->add('mtoOperInafecta', 'No coincide exactamente con la suma inafecta del detalle.');
            }
            if ($exportacion !== DecimalAmount::minorUnits($d['mtoOperExportacion'] ?? 0)) {
                $v->errors()->add('mtoOperExportacion', 'No coincide exactamente con la suma de exportación del detalle.');
            }
            if ($igv !== DecimalAmount::minorUnits($d['mtoIGV'] ?? 0)) {
                $v->errors()->add('mtoIGV', 'No coincide exactamente con la suma del IGV del detalle.');
            }
            if ($gravada + $exonerada + $inafecta + $exportacion + $igv !== DecimalAmount::minorUnits($d['mtoTotal'])) {
                $v->errors()->add('mtoTotal', 'No coincide exactamente con la suma de operaciones + IGV.');
            }
        } catch (\InvalidArgumentException) {
            $v->errors()->add('mtoTotal', 'Los importes de notas deben enviarse como enteros o strings decimales exactos con máximo 2 decimales; cantidades y precios unitarios permiten 6.');
        }
    }

    private function validateSalesAmounts(Validator $v, array $d, float $defaultRate, string $defaultAffectation): void
    {
        $gravada = 0.0;
        $exonerada = 0.0;
        $inafecta = 0.0;
        $exportacion = 0.0;
        $gratuita = 0.0;
        $igv = 0.0;
        $rate = isset($d['igvRate']) ? (float) $d['igvRate'] : $defaultRate;

        foreach ($d['items'] as $index => $item) {
            $affectation = (string) ($item['tipAfeIgv'] ?? $defaultAffectation);
            $lineBase = (float) $item['mtoBaseIgv'];
            $lineIgv = (float) $item['igv'];

            if ($affectation === '10') {
                $expected = round($lineBase * $rate / 100, 2);
                if (abs($expected - $lineIgv) > 0.01) {
                    $v->errors()->add("items.$index.igv", 'El IGV de la línea no coincide con su base y tasa.');
                }
                $gravada += $lineBase;
                $igv += $lineIgv;
            } elseif ($affectation === '20') {
                if (abs($lineIgv) > 0.01) {
                    $v->errors()->add("items.$index.igv", 'Una línea exonerada debe tener IGV igual a 0.');
                }
                $exonerada += $lineBase;
            } elseif ($affectation === '30') {
                if (abs($lineIgv) > 0.01) {
                    $v->errors()->add("items.$index.igv", 'Una línea inafecta debe tener IGV igual a 0.');
                }
                $inafecta += $lineBase;
            } elseif ($affectation === '40') {
                if (abs($lineIgv) > 0.01) {
                    $v->errors()->add("items.$index.igv", 'Una línea de exportación debe tener IGV igual a 0.');
                }
                $exportacion += $lineBase;
            } elseif (in_array($affectation, self::FREE_AFFECTATION_CODES, true)) {
                $gratuita += $lineBase;
            }
        }

        $gravada = round($gravada, 2);
        $exonerada = round($exonerada, 2);
        $inafecta = round($inafecta, 2);
        $exportacion = round($exportacion, 2);
        $gratuita = round($gratuita, 2);
        $igv = round($igv, 2);
        $total = round($gravada + $exonerada + $inafecta + $exportacion + $igv, 2);

        if (abs($gravada - (float) ($d['mtoOperGravada'] ?? 0)) > 0.01) {
            $v->errors()->add('mtoOperGravada', 'No coincide con la suma de bases gravadas del detalle.');
        }
        if (abs($exonerada - (float) ($d['mtoOperExonerada'] ?? 0)) > 0.01) {
            $v->errors()->add('mtoOperExonerada', 'No coincide con la suma de bases exoneradas del detalle.');
        }
        if (abs($inafecta - (float) ($d['mtoOperInafecta'] ?? 0)) > 0.01) {
            $v->errors()->add('mtoOperInafecta', 'No coincide con la suma de bases inafectas del detalle.');
        }
        if (abs($exportacion - (float) ($d['mtoOperExportacion'] ?? 0)) > 0.01) {
            $v->errors()->add('mtoOperExportacion', 'No coincide con la suma de bases de exportación del detalle.');
        }
        if ($gratuita > 0 && abs($gratuita - (float) ($d['mtoOperGratuita'] ?? 0)) > 0.01) {
            $v->errors()->add('mtoOperGratuita', 'No coincide con la suma de operaciones gratuitas del detalle.');
        }
        if (abs($igv - (float) ($d['mtoIGV'] ?? 0)) > 0.01) {
            $v->errors()->add('mtoIGV', 'No coincide con la suma del IGV del detalle.');
        }
        if (abs($total - (float) ($d['mtoTotal'] ?? 0)) > 0.01) {
            $v->errors()->add('mtoTotal', 'No coincide con la suma de operaciones + IGV.');
        }
        if ($total <= 0 && $gratuita <= 0) {
            $v->errors()->add('mtoTotal', 'El monto total debe ser mayor a 0.');
        }
    }

    private function validatePaymentTerms(Validator $v, array $d): void
    {
        $formaPago = $d['formaPago'] ?? null;
        if (! is_array($formaPago) || ($formaPago['tipo'] ?? 'Contado') !== 'Credito') {
            return;
        }
        $issueDate = substr((string) $d['fechaEmision'], 0, 10);
        $cuotas = $formaPago['cuotas'] ?? [];
        $sumCuotas = round(array_sum(array_map(fn ($c) => (float) $c['monto'], $cuotas)), 2);
        $expectedCredit = isset($formaPago['monto'])
            ? round((float) $formaPago['monto'], 2)
            : round((float) $d['mtoTotal'] - (float) ($d['detraccion']['mount'] ?? 0), 2);

        if (abs($sumCuotas - $expectedCredit) > 0.01) {
            $v->errors()->add('formaPago.cuotas', 'La suma de cuotas debe coincidir con el monto pendiente de pago al crédito.');
        }
        foreach ($cuotas as $index => $cuota) {
            if (($cuota['fechaPago'] ?? '') < $issueDate) {
                $v->errors()->add("formaPago.cuotas.$index.fechaPago", 'La fecha de pago de la cuota no puede ser anterior a la fecha de emisión.');
            }
        }
    }
}
