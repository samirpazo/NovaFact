<?php

use App\DTO\DespatchData;
use App\DTO\FacturaData;
use App\Enums\DespatchReason;
use App\Models\Empresa;
use App\Services\Documents\SubmissionCheckpoint;
use App\Services\Facturacion\DespatchService;
use App\Services\Facturacion\FacturaService;
use App\Services\Facturacion\FiscalCompanyFactory;
use App\Services\Facturacion\InvoicePdfService;
use App\Services\Facturacion\SignedXmlDigestValue;
use App\Services\Sunat\GreenterService;
use App\Services\Sunat\Xml\ModernInvoiceBuilder;
use Greenter\Xml\Builder\DespatchBuilder;

function testAgroCompany(): Empresa
{
    return new Empresa([
        'McrRuc' => '20601234567',
        'McrBusinessName' => 'NOVACORE DIGITAL S.A.C.S.',
        'McrTradeName' => 'NOVACORE',
        'McrAddress' => 'AV. EXPORTADORES 100',
        'McrUbigeo' => '150101',
        'McrDepartment' => 'LIMA',
        'McrProvince' => 'LIMA',
        'McrDistrict' => 'LIMA',
        'McrIgvRate' => 18,
    ]);
}

function buildInvoiceXml(array $payload): DOMXPath
{
    $service = new FacturaService(
        Mockery::mock(GreenterService::class),
        Mockery::mock(InvoicePdfService::class),
        app(SubmissionCheckpoint::class),
        new FiscalCompanyFactory,
        app(SignedXmlDigestValue::class),
    );
    $method = new ReflectionMethod(FacturaService::class, 'mapToInvoice');
    $invoice = $method->invoke($service, FacturaData::fromArray($payload), testAgroCompany(), null);
    $xml = (new ModernInvoiceBuilder)->build($invoice);
    $doc = new DOMDocument;
    $doc->loadXML($xml);

    return new DOMXPath($doc);
}

test('it builds UBL 2.1 XML for agro export invoice 0200 in USD with 0 percent IGV and foreign buyer', function () {
    $xpath = buildInvoiceXml([
        'tipoDoc' => '01',
        'tipoOperacion' => '0200',
        'serie' => 'F001',
        'correlativo' => '1',
        'fechaEmision' => '2026-12-07T10:00:00-05:00',
        'tipoMoneda' => 'USD',
        'clientTipoDoc' => '0',
        'clientNumDoc' => 'US-BUYER-99',
        'clientRznSocial' => 'FRESH FRUIT IMPORTERS LLC',
        'mtoOperGravada' => 0,
        'mtoOperExportacion' => 25000.00,
        'mtoIGV' => 0,
        'mtoTotal' => 25000.00,
        'formaPago' => [
            'tipo' => 'Credito',
            'monto' => 25000.00,
            'cuotas' => [
                ['monto' => 12500.00, 'fechaPago' => '2027-01-07'],
                ['monto' => 12500.00, 'fechaPago' => '2027-02-07'],
            ],
        ],
        'items' => [[
            'codigo' => 'MANGO-KENT-4KG',
            'descripcion' => 'Mango Kent Fresco Caja 4KG',
            'unidad' => 'BX',
            'tipAfeIgv' => '40',
            'cantidad' => 2500,
            'mtoBaseIgv' => 25000.00,
            'igv' => 0,
            'mtoValorUnitario' => 10.00,
            'mtoValorVenta' => 25000.00,
            'mtoPrecioUnitario' => 10.00,
        ]],
    ]);

    expect($xpath->evaluate('string(//*[local-name()="InvoiceTypeCode"]/@listID)'))->toBe('0200')
        ->and($xpath->evaluate('string(//*[local-name()="DocumentCurrencyCode"])'))->toBe('USD')
        ->and($xpath->evaluate('string(//*[local-name()="TaxExemptionReasonCode"])'))->toBe('40')
        ->and($xpath->evaluate('string(//*[local-name()="Note"][@languageLocaleID="1000"])'))->toContain('DÓLARES AMERICANOS')
        ->and($xpath->evaluate('count(//*[local-name()="PaymentTerms"][*[local-name()="PaymentMeansID"]="Credito"])'))->toBe(1.0)
        ->and($xpath->evaluate('count(//*[local-name()="PaymentTerms"][*[local-name()="PaymentMeansID"]="Cuota001"])'))->toBe(1.0)
        ->and($xpath->evaluate('count(//*[local-name()="PaymentTerms"][*[local-name()="PaymentMeansID"]="Cuota002"])'))->toBe(1.0);
});

test('it builds UBL 2.1 XML for internal USD invoice with 18 percent IGV and detraction 1001', function () {
    $xpath = buildInvoiceXml([
        'tipoDoc' => '01',
        'tipoOperacion' => '1001',
        'serie' => 'F001',
        'correlativo' => '2',
        'fechaEmision' => '2026-12-07T10:00:00-05:00',
        'tipoMoneda' => 'USD',
        'clientTipoDoc' => '6',
        'clientNumDoc' => '20100000001',
        'clientRznSocial' => 'CLIENTE LOCAL S.A.C.',
        'mtoOperGravada' => 1000.00,
        'mtoIGV' => 180.00,
        'mtoTotal' => 1180.00,
        'detraccion' => [
            'codBienDetraccion' => '027',
            'codMedioPago' => '001',
            'ctaBanco' => '00-000-123456',
            'percent' => 4.0,
            'mount' => 177.00,
        ],
        'items' => [[
            'codigo' => 'SERV-PACK',
            'descripcion' => 'Servicio de Maquila y Empaque',
            'unidad' => 'ZZ',
            'tipAfeIgv' => '10',
            'cantidad' => 1,
            'mtoBaseIgv' => 1000.00,
            'igv' => 180.00,
            'mtoValorUnitario' => 1000.00,
            'mtoValorVenta' => 1000.00,
            'mtoPrecioUnitario' => 1180.00,
        ]],
    ]);

    expect($xpath->evaluate('string(//*[local-name()="InvoiceTypeCode"]/@listID)'))->toBe('1001')
        ->and($xpath->evaluate('string(//*[local-name()="DocumentCurrencyCode"])'))->toBe('USD')
        ->and($xpath->evaluate('string(//*[local-name()="InvoiceLine"]//*[local-name()="Percent"])'))->toBe('18')
        ->and($xpath->evaluate('string(//*[local-name()="Note"][@languageLocaleID="2006"])'))->toBe('OPERACIÓN SUJETA A DETRACCIÓN')
        ->and($xpath->evaluate('string(//*[local-name()="PayeeFinancialAccount"]/*[local-name()="ID"])'))->toBe('00-000-123456');
});

test('it maps SUNAT Catalog 20 export reason 09 with port and container in GRE XML', function () {
    expect(DespatchReason::Export->value)->toBe('09');

    $service = new DespatchService(new FiscalCompanyFactory);
    $despatch = $service->map(testAgroCompany(), DespatchData::fromArray([
        'tipoDoc' => '09',
        'serie' => 'T001',
        'correlativo' => '1',
        'fechaEmision' => '2026-12-07T10:00:00-05:00',
        'destinatario' => [
            'tipo_documento' => '0',
            'numero_documento' => 'US-BUYER-99',
            'razon_social' => 'FRESH FRUIT IMPORTERS LLC',
        ],
        'traslado' => [
            'motivo' => '09',
            'modalidad' => '01',
            'fecha_inicio' => '2026-12-07',
            'peso_bruto' => '10500.000',
            'unidad_peso' => 'KGM',
            'bultos' => 2500,
            'origen' => ['ubigeo' => '200101', 'direccion' => 'PLANTA PACKING PIURA'],
            'destino' => ['ubigeo' => '200501', 'direccion' => 'TERMINAL PORTUARIO PAITA'],
            'transportista' => [
                'tipo_documento' => '6',
                'numero_documento' => '20555555551',
                'razon_social' => 'TRANSPORTES PAITA S.A.C.',
                'registro_mtc' => 'MTC12345',
            ],
            'puerto' => ['codigo' => 'PAI', 'nombre' => 'PUERTO DE PAITA'],
            'contenedores' => ['MSKU1234567'],
        ],
        'bienes' => [[
            'codigo' => 'MANGO-KENT-4KG',
            'descripcion' => 'Mango Kent Fresco Caja 4KG',
            'unidad' => 'BX',
            'cantidad' => '2500',
        ]],
    ]));

    $xml = (new DespatchBuilder)->build($despatch);
    $doc = new DOMDocument;
    $doc->loadXML($xml);
    $xpath = new DOMXPath($doc);

    expect($xpath->evaluate('string(//*[local-name()="HandlingCode"])'))->toBe('09')
        ->and($xpath->evaluate('string(//*[local-name()="FirstArrivalPortLocation"]/*[local-name()="ID"])'))->toBe('PAI')
        ->and($xpath->evaluate('string(//*[local-name()="TransportHandlingUnit"]/*[local-name()="Package"]/*[local-name()="TraceID"])'))->toBe('MSKU1234567');
});
