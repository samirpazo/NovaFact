<?php

namespace App\DTO;

class FacturaData
{
    public function __construct(
        public string $tipoDoc,
        public ?string $serie,
        public ?string $correlativo,
        public string $fechaEmision,
        public string $tipoMoneda,
        public string $clientTipoDoc,
        public string $clientNumDoc,
        public string $clientRznSocial,
        public float $mtoOperGravada,
        public float $mtoIGV,
        public float $mtoTotal,
        public array $items,
        public ?float $igvRate = null,
        public ?string $observaciones = null,
        public array $guias = [],
        public array $anticipos = [],
        public float $mtoTotalAnticipos = 0.0,
        public float $sumDsctoGlobal = 0.0,
        public ?string $idempotencyKey = null,
        public string $tipoOperacion = '0101',
        public float $mtoOperExonerada = 0.0,
        public float $mtoOperInafecta = 0.0,
        public float $mtoOperExportacion = 0.0,
        public float $mtoOperGratuita = 0.0,
        public ?array $formaPago = null,
        public ?array $detraccion = null,
    ) {}

    public static function fromArray(array $data): self
    {
        return new self(
            tipoDoc: $data['tipoDoc'] ?? '01',
            serie: $data['serie'] ?? null,
            correlativo: $data['correlativo'] ?? null,
            fechaEmision: $data['fechaEmision'],
            tipoMoneda: $data['tipoMoneda'] ?? 'PEN',
            clientTipoDoc: $data['clientTipoDoc'],
            clientNumDoc: $data['clientNumDoc'],
            clientRznSocial: $data['clientRznSocial'],
            mtoOperGravada: (float) ($data['mtoOperGravada'] ?? 0.0),
            mtoIGV: (float) ($data['mtoIGV'] ?? 0.0),
            mtoTotal: (float) $data['mtoTotal'],
            items: $data['items'] ?? [],
            igvRate: isset($data['igvRate']) ? (float) $data['igvRate'] : null,
            observaciones: $data['observaciones'] ?? null,
            guias: $data['guias'] ?? [],
            anticipos: $data['anticipos'] ?? [],
            mtoTotalAnticipos: (float) ($data['mtoTotalAnticipos'] ?? 0.0),
            sumDsctoGlobal: (float) ($data['sumDsctoGlobal'] ?? 0.0),
            idempotencyKey: $data['_idempotency_key'] ?? null,
            tipoOperacion: (string) ($data['tipoOperacion'] ?? '0101'),
            mtoOperExonerada: (float) ($data['mtoOperExonerada'] ?? 0.0),
            mtoOperInafecta: (float) ($data['mtoOperInafecta'] ?? 0.0),
            mtoOperExportacion: (float) ($data['mtoOperExportacion'] ?? 0.0),
            mtoOperGratuita: (float) ($data['mtoOperGratuita'] ?? 0.0),
            formaPago: isset($data['formaPago']) && is_array($data['formaPago']) ? $data['formaPago'] : null,
            detraccion: isset($data['detraccion']) && is_array($data['detraccion']) ? $data['detraccion'] : null,
        );
    }
}
