<?php

use App\Enums\CreditNoteReason;
use App\DTO\FacturaData;
use App\Models\Empresa;
use App\Services\Documents\AdmitElectronicDocument;
use App\Services\Facturacion\NoteService;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;

require_once __DIR__.'/../Support/PipelineDatabase.php';

beforeEach(fn () => bootPipelineDatabase());
afterEach(function () {
    if (isset($this->pipelineSchema)) {
        DB::statement('DROP SCHEMA "'.$this->pipelineSchema.'" CASCADE');
        DB::disconnect('pipeline_test');
    }
});

it('admits invoices and notes denominated in EUR and GBP', function (string $currency) {
    $invoice = pipelinePayload();
    $invoice['tipoMoneda'] = $currency;
    expect(app(AdmitElectronicDocument::class)->execute(pipelineContext('currency-invoice-'.$currency), $invoice)->documentId)->toBeGreaterThan(0);

    $note = notePayload('07', 'external');
    $note['tipoMoneda'] = $currency;
    $note['reference']['currency'] = $currency;
    expect(app(AdmitElectronicDocument::class)->execute(pipelineContext('currency-note-'.$currency), $note)->documentId)->toBeGreaterThan(0);
})->with(['EUR', 'GBP']);

it('includes all operation bases when building a note subtotal', function () {
    $payload = notePayload('07', 'external');
    $payload['mtoOperGravada'] = 0;
    $payload['mtoOperExonerada'] = 20;
    $payload['mtoOperInafecta'] = 30;
    $payload['mtoOperExportacion'] = 40;
    $payload['mtoIGV'] = 0;
    $data = FacturaData::fromArray($payload);
    $service = app(NoteService::class);
    $note = $service->map($data, $payload['reference'], Empresa::firstOrFail(), '90.00', 90);
    expect($note->getSubTotal())->toBe(90.0);
});

it('recognizes credit note reasons 11 and 13 under UBL 2.1', function (string $code) {
    expect(CreditNoteReason::tryFrom($code))->not->toBeNull()
        ->and(CreditNoteReason::from($code)->supportedByCurrentTaxContract())->toBeTrue();
})->with(['11', '13']);
