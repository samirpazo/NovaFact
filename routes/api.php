<?php

use App\Http\Controllers\Api\CompanyConfigController;
use App\Http\Controllers\Api\DocumentEmissionController;
use App\Http\Controllers\Api\DocumentFileController;
use App\Http\Controllers\Api\EstablishmentController;
use App\Http\Controllers\Api\FiscalOperationController;
use App\Http\Controllers\Api\SeriesConfigController;
use App\Http\Controllers\Api\WebhookSubscriptionController;
use Illuminate\Support\Facades\Route;

Route::middleware(['session.token', 'throttle:billing-api'])->group(function () {
    Route::prefix('webhooks/subscriptions')->group(function () {
        Route::get('/', [WebhookSubscriptionController::class, 'index']);
        Route::post('/', [WebhookSubscriptionController::class, 'store']);
        Route::get('{id}', [WebhookSubscriptionController::class, 'show'])->whereNumber('id');
        Route::patch('{id}', [WebhookSubscriptionController::class, 'update'])->whereNumber('id');
        Route::delete('{id}', [WebhookSubscriptionController::class, 'destroy'])->whereNumber('id');
        Route::post('{id}/rotate-secret', [WebhookSubscriptionController::class, 'rotate'])->whereNumber('id');
    });

    Route::prefix('facturacion')->group(function () {
        Route::get('configuracion/establecimientos', [EstablishmentController::class, 'index']);
        Route::post('configuracion/establecimientos', [EstablishmentController::class, 'store']);
        Route::patch('configuracion/establecimientos/{id}', [EstablishmentController::class, 'update'])->whereNumber('id');

        Route::get('configuracion/series', [SeriesConfigController::class, 'index']);
        Route::post('configuracion/series', [SeriesConfigController::class, 'store']);
        Route::patch('configuracion/series/{id}', [SeriesConfigController::class, 'update'])->whereNumber('id');

        Route::get('configuracion/empresa', [CompanyConfigController::class, 'show']);
        Route::put('configuracion/empresa', [CompanyConfigController::class, 'update']);
        Route::post('configuracion/empresa/logo', [CompanyConfigController::class, 'updateLogo']);
        Route::put('configuracion/empresa/credenciales-sol', [CompanyConfigController::class, 'updateSolCredentials']);
        Route::put('configuracion/empresa/credenciales-gre', [CompanyConfigController::class, 'updateGreCredentials']);
        Route::post('configuracion/empresa/certificado', [CompanyConfigController::class, 'updateCertificate']);

        Route::post('emitir-factura', [DocumentEmissionController::class, 'emitFactura']);
        Route::post('emitir-guia', [DocumentEmissionController::class, 'emitGuia']);
        Route::get('documents', [DocumentEmissionController::class, 'listDocuments']);
        Route::get('documents/by-reference/{externalReference}', [DocumentEmissionController::class, 'showByExternalReference'])
            ->where('externalReference', '[A-Za-z0-9._:\/-]+');
        Route::get('submissions/{submissionId}', [DocumentEmissionController::class, 'estadoEnvio']);
        Route::get('historial-guia/{ticket}', [DocumentEmissionController::class, 'consultarHistorialGuia']);

        Route::post('boletas/resumen-diario', [FiscalOperationController::class, 'summary']);
        Route::post('boletas/baja', [FiscalOperationController::class, 'void']);
        Route::get('boletas/resumen/{ticket}', [FiscalOperationController::class, 'ticket']);
        Route::get('operations/{id}', [FiscalOperationController::class, 'show'])->whereNumber('id');
        Route::get('operations/{id}/files/{type}', [FiscalOperationController::class, 'file'])->whereNumber('id')->whereIn('type', ['xml', 'cdr']);

        Route::get('documents/{documentId}/files/{tipo}', [DocumentFileController::class, 'downloadByDocument'])
            ->whereNumber('documentId')
            ->whereIn('tipo', ['pdf', 'xml', 'zip', 'cdr']);
        Route::get('archivo/{tipo}/{nombre}', [DocumentFileController::class, 'downloadByName'])
            ->whereIn('tipo', ['pdf', 'xml', 'zip', 'cdr'])
            ->where('nombre', '[A-Za-z0-9._-]+');
    });
});
