<?php

namespace App\Services\Documents;

use App\DTO\FacturaData;
use App\Enums\DocumentType;
use App\Support\DecimalAmount;
use Carbon\CarbonImmutable;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;

final class SalesPayloadNormalizer
{
    /**
     * Canonical request before platform numbering. Missing nullable fields and
     * explicit null are equivalent. Note decimals become fixed-scale strings;
     * object keys are sorted by PayloadCodec and array order remains significant.
     */
    public function request(array $payload): array
    {
        unset($payload['correlativo'], $payload['_idempotency_key'], $payload['external_reference']);

        return $this->normalize($payload);
    }

    public function processing(array $payload, string $series, int $correlative, float $defaultIgvRate): array
    {
        $payload = $this->normalize($payload);
        $payload['serie'] = $series;
        $payload['correlativo'] = (string) $correlative;
        $payload['igvRate'] ??= $defaultIgvRate;

        return $payload;
    }

    private function normalize(array $payload): array
    {
        $data = FacturaData::fromArray($payload);
        $normalized = [
            'tipoDoc' => $data->tipoDoc,
            'establishment' => isset($payload['establishment']) ? trim((string) $payload['establishment']) : null,
            'serie' => $data->serie,
            'fechaEmision' => CarbonImmutable::parse($data->fechaEmision, date_default_timezone_get())->format('c'),
            'tipoMoneda' => $data->tipoMoneda,
            'clientTipoDoc' => $data->clientTipoDoc,
            'clientNumDoc' => $data->clientNumDoc,
            'clientRznSocial' => $data->clientRznSocial,
            'mtoOperGravada' => $data->mtoOperGravada,
            'mtoOperExonerada' => array_key_exists('mtoOperExonerada', $payload) ? $data->mtoOperExonerada : null,
            'mtoOperInafecta' => array_key_exists('mtoOperInafecta', $payload) ? $data->mtoOperInafecta : null,
            'mtoOperExportacion' => array_key_exists('mtoOperExportacion', $payload) ? $data->mtoOperExportacion : null,
            'mtoOperGratuita' => array_key_exists('mtoOperGratuita', $payload) ? $data->mtoOperGratuita : null,
            'mtoIGV' => $data->mtoIGV,
            'mtoTotal' => $data->mtoTotal,
            'tipoOperacion' => array_key_exists('tipoOperacion', $payload) ? $data->tipoOperacion : null,
            'formaPago' => $this->normalizeFormaPago($data->formaPago),
            'detraccion' => $this->normalizeDetraccion($data->detraccion),
            'items' => array_map(fn (array $item): array => array_filter([
                'codigo' => $item['codigo'] ?? null,
                'descripcion' => $item['descripcion'],
                'unidad' => $item['unidad'] ?? 'NIU',
                'tipAfeIgv' => isset($item['tipAfeIgv']) ? (string) $item['tipAfeIgv'] : null,
                'cantidad' => (float) $item['cantidad'],
                'mtoBaseIgv' => (float) $item['mtoBaseIgv'],
                'igv' => (float) $item['igv'],
                'mtoValorUnitario' => (float) $item['mtoValorUnitario'],
                'mtoValorVenta' => (float) $item['mtoValorVenta'],
                'mtoPrecioUnitario' => (float) $item['mtoPrecioUnitario'],
            ], static fn (mixed $v, string $k): bool => $k !== 'tipAfeIgv' || $v !== null, ARRAY_FILTER_USE_BOTH), $data->items),
            'igvRate' => $data->igvRate,
            'observaciones' => $data->observaciones,
            'guias' => $data->guias,
            'anticipos' => $data->anticipos,
            'mtoTotalAnticipos' => $data->mtoTotalAnticipos,
            'sumDsctoGlobal' => $data->sumDsctoGlobal,
            'reference' => isset($payload['reference']) && is_array($payload['reference'])
                ? $this->normalizeReference($payload['reference']) : null,
        ];

        if (DocumentType::tryFrom($data->tipoDoc)?->isNote()) {
            try {
                foreach (['mtoOperGravada', 'mtoOperExonerada', 'mtoOperInafecta', 'mtoOperExportacion', 'mtoIGV', 'mtoTotal'] as $field) {
                    if (array_key_exists($field, $payload) && $payload[$field] !== null) {
                        $normalized[$field] = DecimalAmount::normalize($payload[$field], 2);
                    }
                }
                foreach ($normalized['items'] as $index => &$item) {
                    $source = $payload['items'][$index];
                    foreach (['mtoBaseIgv', 'igv', 'mtoValorVenta'] as $field) {
                        $item[$field] = DecimalAmount::normalize($source[$field], 2);
                    }
                    foreach (['cantidad', 'mtoValorUnitario', 'mtoPrecioUnitario'] as $field) {
                        $item[$field] = DecimalAmount::normalize($source[$field], 6);
                    }
                }
                unset($item);
            } catch (\InvalidArgumentException $exception) {
                throw new UnprocessableEntityHttpException('Note monetary totals require exact non-negative decimals with at most two places; quantities and unit prices allow six.');
            }
        }

        return array_filter($normalized, static fn (mixed $value): bool => $value !== null);
    }

    private function normalizeReference(array $reference): array
    {
        return array_filter([
            'kind' => $reference['kind'] ?? null,
            'document_id' => isset($reference['document_id']) ? (int) $reference['document_id'] : null,
            'document_type' => $reference['document_type'] ?? null,
            'series' => isset($reference['series']) ? strtoupper((string) $reference['series']) : null,
            'correlative' => isset($reference['correlative']) ? (int) $reference['correlative'] : null,
            'issue_date' => isset($reference['issue_date']) ? substr((string) $reference['issue_date'], 0, 10) : null,
            'currency' => $reference['currency'] ?? null,
            'customer_document_type' => $reference['customer_document_type'] ?? null,
            'customer_document_number' => $reference['customer_document_number'] ?? null,
            'reason_code' => $reference['reason_code'] ?? null,
            'reason' => isset($reference['reason']) ? trim((string) $reference['reason']) : null,
        ], static fn (mixed $value): bool => $value !== null);
    }

    private function normalizeFormaPago(?array $formaPago): ?array
    {
        if (! $formaPago) {
            return null;
        }
        $normalized = ['tipo' => (string) ($formaPago['tipo'] ?? 'Contado')];
        if (isset($formaPago['monto'])) {
            $normalized['monto'] = round((float) $formaPago['monto'], 2);
        }
        if (! empty($formaPago['cuotas']) && is_array($formaPago['cuotas'])) {
            $normalized['cuotas'] = array_map(fn (array $c): array => [
                'monto' => round((float) $c['monto'], 2),
                'fechaPago' => substr((string) $c['fechaPago'], 0, 10),
            ], array_values($formaPago['cuotas']));
        }

        return $normalized;
    }

    private function normalizeDetraccion(?array $detraccion): ?array
    {
        if (! $detraccion) {
            return null;
        }

        return array_filter([
            'codBienDetraccion' => (string) $detraccion['codBienDetraccion'],
            'codMedioPago' => (string) ($detraccion['codMedioPago'] ?? '001'),
            'ctaBanco' => trim((string) $detraccion['ctaBanco']),
            'percent' => round((float) $detraccion['percent'], 2),
            'mount' => round((float) $detraccion['mount'], 2),
        ], static fn (mixed $v): bool => $v !== null);
    }
}
