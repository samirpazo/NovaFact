<?php

use App\Models\Empresa;
use App\Models\McrApiClient;
use App\Services\Auth\ApiCredentialService;

require_once __DIR__.'/../Support/PipelineDatabase.php';

beforeEach(function () {
    bootPipelineDatabase();
});

test('it lists and queries documents by external reference scoped to the consumer', function () {
    $emit = $this->withToken('test-token')
        ->withHeader('Idempotency-Key', 'query-inv-01')
        ->postJson('/api/facturacion/emitir-factura', [
            'tipoDoc' => '01',
            'external_reference' => 'SAL-INV-2026-001',
            'fechaEmision' => '2026-12-07T10:00:00-05:00',
            'tipoMoneda' => 'PEN',
            'clientTipoDoc' => '6',
            'clientNumDoc' => '20100000001',
            'clientRznSocial' => 'AGRO CLIENTE S.A.C.',
            'mtoOperGravada' => 100.00,
            'mtoIGV' => 18.00,
            'mtoTotal' => 118.00,
            'items' => [[
                'descripcion' => 'Servicio Agrícola',
                'cantidad' => 1,
                'mtoBaseIgv' => 100.00,
                'igv' => 18.00,
                'mtoValorUnitario' => 100.00,
                'mtoValorVenta' => 100.00,
                'mtoPrecioUnitario' => 118.00,
            ]],
        ])->assertStatus(202);

    $this->withToken('test-token')
        ->getJson('/api/facturacion/documents?document_type=01&series=F001')
        ->assertOk()
        ->assertJsonPath('meta.total', 1)
        ->assertJsonPath('data.0.document_id', $emit->json('document_id'))
        ->assertJsonPath('data.0.external_reference', 'SAL-INV-2026-001');

    $this->withToken('test-token')
        ->getJson('/api/facturacion/documents/by-reference/SAL-INV-2026-001')
        ->assertOk()
        ->assertJsonPath('data.document_id', $emit->json('document_id'))
        ->assertJsonPath('data.submission_id', $emit->json('submission_id'));

    $this->withToken('test-token')
        ->getJson('/api/facturacion/documents/by-reference/NO-EXISTE')
        ->assertStatus(404);
});

test('it manages series and GRE OAuth credentials with admin permission and prevents correlative rollback', function () {
    $client = McrApiClient::firstOrFail();
    $company = Empresa::firstOrFail();
    $admin = app(ApiCredentialService::class)->issue($client->getKey(), [$company->getKey()], ['admin']);
    $adminToken = $admin['token'];
    $nonAdminToken = app(ApiCredentialService::class)->issue($client->getKey(), [$company->getKey()], ['read', 'emit'])['token'];

    // Non-admin token is rejected
    $this->withToken($nonAdminToken)->getJson('/api/facturacion/configuracion/series')->assertStatus(403);

    // Create a new valid series F002 using default establishment
    $created = $this->withToken($adminToken)
        ->postJson('/api/facturacion/configuracion/series', [
            'document_type' => '01',
            'series_code' => 'F002',
            'next_correlative' => 10,
        ])->assertStatus(201)
        ->assertJsonPath('data.series_code', 'F002')
        ->assertJsonPath('data.next_correlative', 10);

    // Invalid prefix rejected
    $this->withToken($adminToken)
        ->postJson('/api/facturacion/configuracion/series', [
            'document_type' => '09',
            'series_code' => 'F099',
        ])->assertStatus(422);

    // Emit one invoice on F002 (correlative 10)
    $this->withToken('test-token')
        ->withHeader('Idempotency-Key', 'series-lock-01')
        ->postJson('/api/facturacion/emitir-factura', [
            'tipoDoc' => '01',
            'serie' => 'F002',
            'fechaEmision' => '2026-12-07T10:00:00-05:00',
            'tipoMoneda' => 'PEN',
            'clientTipoDoc' => '6',
            'clientNumDoc' => '20100000001',
            'clientRznSocial' => 'AGRO CLIENTE S.A.C.',
            'mtoOperGravada' => 100.00,
            'mtoIGV' => 18.00,
            'mtoTotal' => 118.00,
            'items' => [[
                'descripcion' => 'Servicio',
                'cantidad' => 1,
                'mtoBaseIgv' => 100.00,
                'igv' => 18.00,
                'mtoValorUnitario' => 100.00,
                'mtoValorVenta' => 100.00,
                'mtoPrecioUnitario' => 118.00,
            ]],
        ])->assertStatus(202);

    // Rolling back next_correlative to 10 (already issued) must fail with 422
    $this->withToken($adminToken)
        ->patchJson('/api/facturacion/configuracion/series/'.$created->json('data.id'), [
            'next_correlative' => 10,
        ])->assertStatus(422);

    // Advancing next_correlative to 25 succeeds
    $this->withToken($adminToken)
        ->patchJson('/api/facturacion/configuracion/series/'.$created->json('data.id'), [
            'next_correlative' => 25,
        ])->assertOk()
        ->assertJsonPath('data.next_correlative', 25);

    // Configure GRE OAuth credentials and verify companyConfig metadata
    $this->withToken($adminToken)
        ->putJson('/api/facturacion/configuracion/empresa/credenciales-gre', [
            'client_id' => 'gre-client-id-demo',
            'client_secret' => 'gre-super-secret',
        ])->assertOk()
        ->assertJsonPath('has_gre_oauth', true);

    $this->withToken($adminToken)
        ->getJson('/api/facturacion/configuracion/empresa')
        ->assertOk()
        ->assertJsonPath('company.has_gre_oauth', true)
        ->assertJsonStructure(['company' => ['has_gre_oauth', 'has_logo', 'has_sol_credentials', 'has_certificate']]);
});
