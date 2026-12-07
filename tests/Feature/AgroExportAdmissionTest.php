<?php

use App\Models\McrDocument;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

require_once __DIR__.'/../Support/PipelineDatabase.php';

beforeEach(function () {
    bootPipelineDatabase();
});

test('it admits agro export invoice 0200 in USD on credit and preserves observaciones and guias', function () {
    $response = $this->withToken('test-token')
        ->withHeader('Idempotency-Key', 'agro-export-inv-1')
        ->postJson('/api/facturacion/emitir-factura', [
            'tipoDoc' => '01',
            'tipoOperacion' => '0200',
            'external_reference' => 'SAL-INV-1001',
            'fechaEmision' => '2026-12-07T10:00:00-05:00',
            'tipoMoneda' => 'USD',
            'clientTipoDoc' => '0',
            'clientNumDoc' => 'US-99999',
            'clientRznSocial' => 'GLOBAL AGRO IMPORTS LLC',
            'mtoOperGravada' => 0,
            'mtoOperExportacion' => 15000.00,
            'mtoIGV' => 0,
            'mtoTotal' => 15000.00,
            'observaciones' => 'FOB PAITA - CONTENEDOR MSKU1234567',
            'guias' => [['tipoDoc' => '09', 'nroDoc' => 'T001-00000012']],
            'formaPago' => [
                'tipo' => 'Credito',
                'monto' => 15000.00,
                'cuotas' => [
                    ['monto' => 15000.00, 'fechaPago' => '2027-01-15'],
                ],
            ],
            'items' => [[
                'codigo' => 'UVA-RED',
                'descripcion' => 'Uva Red Globe Caja 8.2KG',
                'unidad' => 'BX',
                'tipAfeIgv' => '40',
                'cantidad' => 1000,
                'mtoBaseIgv' => 15000.00,
                'igv' => 0,
                'mtoValorUnitario' => 15.00,
                'mtoValorVenta' => 15000.00,
                'mtoPrecioUnitario' => 15.00,
            ]],
        ]);

    $response->assertStatus(202)->assertJsonPath('status', 'queued');

    $doc = McrDocument::findOrFail($response->json('document_id'));
    $storedPayload = json_decode(DB::table('McrDocumentPayload')->where('McrDocumentID', $doc->getKey())->value('McrPayload'), true);

    expect($doc->McrOperationType)->toBe('0200')
        ->and((float) $doc->McrExportAmount)->toBe(15000.0)
        ->and($doc->McrPaymentTerms)->toBe('Credito')
        ->and($doc->McrPaymentInstallments)->toHaveCount(1)
        ->and($storedPayload['observaciones'])->toBe('FOB PAITA - CONTENEDOR MSKU1234567')
        ->and($storedPayload['guias'])->toBe([['nroDoc' => 'T001-00000012', 'tipoDoc' => '09']]);
});

test('it rejects internal invoice without RUC and credit invoice with past installment date', function () {
    $this->withToken('test-token')
        ->withHeader('Idempotency-Key', 'agro-bad-client')
        ->postJson('/api/facturacion/emitir-factura', [
            'tipoDoc' => '01',
            'tipoOperacion' => '0101',
            'fechaEmision' => '2026-12-07T10:00:00-05:00',
            'tipoMoneda' => 'USD',
            'clientTipoDoc' => '0',
            'clientNumDoc' => 'NO-RUC',
            'clientRznSocial' => 'SIN RUC',
            'mtoOperGravada' => 100.00,
            'mtoIGV' => 18.00,
            'mtoTotal' => 118.00,
            'items' => [[
                'descripcion' => 'Producto',
                'cantidad' => 1,
                'mtoBaseIgv' => 100.00,
                'igv' => 18.00,
                'mtoValorUnitario' => 100.00,
                'mtoValorVenta' => 100.00,
                'mtoPrecioUnitario' => 118.00,
            ]],
        ])->assertStatus(422)->assertJsonValidationErrors(['clientTipoDoc']);

    $this->withToken('test-token')
        ->withHeader('Idempotency-Key', 'agro-bad-credit')
        ->postJson('/api/facturacion/emitir-factura', [
            'tipoDoc' => '01',
            'tipoOperacion' => '0101',
            'fechaEmision' => '2026-12-07T10:00:00-05:00',
            'tipoMoneda' => 'PEN',
            'clientTipoDoc' => '6',
            'clientNumDoc' => '20100000001',
            'clientRznSocial' => 'CLIENTE LOCAL S.A.C.',
            'mtoOperGravada' => 100.00,
            'mtoIGV' => 18.00,
            'mtoTotal' => 118.00,
            'formaPago' => [
                'tipo' => 'Credito',
                'monto' => 118.00,
                'cuotas' => [['monto' => 118.00, 'fechaPago' => '2026-12-01']],
            ],
            'items' => [[
                'descripcion' => 'Producto',
                'cantidad' => 1,
                'mtoBaseIgv' => 100.00,
                'igv' => 18.00,
                'mtoValorUnitario' => 100.00,
                'mtoValorVenta' => 100.00,
                'mtoPrecioUnitario' => 118.00,
            ]],
        ])->assertStatus(422)->assertJsonValidationErrors(['formaPago.cuotas.0.fechaPago']);
});

test('it downloads artifacts by document id and indexed filename without full table scan', function () {
    Storage::fake('local');
    $response = $this->withToken('test-token')
        ->withHeader('Idempotency-Key', 'agro-file-dl')
        ->postJson('/api/facturacion/emitir-factura', [
            'tipoDoc' => '01',
            'fechaEmision' => '2026-12-07T10:00:00-05:00',
            'tipoMoneda' => 'PEN',
            'clientTipoDoc' => '6',
            'clientNumDoc' => '20100000001',
            'clientRznSocial' => 'CLIENTE S.A.C.',
            'mtoOperGravada' => 100.00,
            'mtoIGV' => 18.00,
            'mtoTotal' => 118.00,
            'items' => [[
                'descripcion' => 'Producto',
                'cantidad' => 1,
                'mtoBaseIgv' => 100.00,
                'igv' => 18.00,
                'mtoValorUnitario' => 100.00,
                'mtoValorVenta' => 100.00,
                'mtoPrecioUnitario' => 118.00,
            ]],
        ])->assertStatus(202);

    $docId = $response->json('document_id');
    Storage::disk('local')->put('facturacion/pdf/test-doc.pdf', '%PDF-1.4 fake');
    McrDocument::whereKey($docId)->update(['McrPdfPath' => 'facturacion/pdf/test-doc.pdf']);

    $this->withToken('test-token')->get('/api/facturacion/documents/'.$docId.'/files/pdf')->assertOk();
    $this->withToken('test-token')->get('/api/facturacion/archivo/pdf/test-doc.pdf')->assertOk();
});
