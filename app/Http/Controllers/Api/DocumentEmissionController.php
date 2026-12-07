<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreFacturaRequest;
use App\Http\Requests\StoreGuiaRequest;
use App\Services\Auth\ApiScope;
use App\Services\Documents\AdmitElectronicDocument;
use App\Services\Documents\LegacyAdmissionContextResolver;
use App\Services\Facturacion\SignedXmlDigestValue;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class DocumentEmissionController extends Controller
{
    public function emitFactura(StoreFacturaRequest $request): JsonResponse
    {
        $payload = $request->validated();
        $context = app(LegacyAdmissionContextResolver::class)->resolve($request);
        unset($payload['external_reference']);

        return response()->json(app(AdmitElectronicDocument::class)->execute($context, $payload)->toArray(), 202);
    }

    public function emitGuia(StoreGuiaRequest $request): JsonResponse
    {
        $payload = $request->validated();
        $context = app(LegacyAdmissionContextResolver::class)->resolve($request);
        unset($payload['external_reference']);

        return response()->json(app(AdmitElectronicDocument::class)->execute($context, $payload)->toArray(), 202);
    }

    public function listDocuments(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'document_type' => ['sometimes', 'in:01,03,07,08,09,31'],
            'status' => ['sometimes', 'string', 'max:30'],
            'from' => ['sometimes', 'date_format:Y-m-d'],
            'to' => ['sometimes', 'date_format:Y-m-d'],
            'external_reference' => ['sometimes', 'string', 'max:150'],
            'series' => ['sometimes', 'string', 'max:4'],
            'correlative' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);

        $query = ApiScope::from($request)->documents(DB::table('McrDocument as d'), 'd.')
            ->orderByDesc('d.McrDocumentID');

        if (isset($filters['document_type'])) {
            $query->where('d.McrDocumentType', $filters['document_type']);
        }
        if (isset($filters['status'])) {
            $query->where('d.McrStatus', $filters['status']);
        }
        if (isset($filters['from'])) {
            $query->where('d.McrIssueDate', '>=', $filters['from']);
        }
        if (isset($filters['to'])) {
            $query->where('d.McrIssueDate', '<=', $filters['to']);
        }
        if (isset($filters['external_reference'])) {
            $query->where('d.McrExternalReference', $filters['external_reference']);
        }
        if (isset($filters['series'])) {
            $query->where('d.McrSeriesCode', strtoupper($filters['series']));
        }
        if (isset($filters['correlative'])) {
            $query->where('d.McrCorrelative', $filters['correlative']);
        }

        $page = $query->paginate($filters['per_page'] ?? 20);
        $docIds = collect($page->items())->pluck('McrDocumentID')->all();
        $latestSubmissions = $docIds === []
            ? collect()
            : DB::table('McrSunatSubmission')
                ->whereIn('McrDocumentID', $docIds)
                ->orderByDesc('McrSunatSubmissionID')
                ->get()
                ->unique('McrDocumentID')
                ->keyBy('McrDocumentID');

        $items = collect($page->items())->map(fn ($doc) => $this->documentView($doc, $latestSubmissions->get($doc->McrDocumentID)))->values();

        return response()->json([
            'data' => $items,
            'meta' => [
                'current_page' => $page->currentPage(),
                'per_page' => $page->perPage(),
                'total' => $page->total(),
                'last_page' => $page->lastPage(),
            ],
        ]);
    }

    public function showByExternalReference(Request $request, string $externalReference): JsonResponse
    {
        $doc = ApiScope::from($request)->documents(DB::table('McrDocument as d'), 'd.')
            ->where('d.McrExternalReference', $externalReference)
            ->first();
        if (! $doc) {
            return response()->json(['message' => 'Documento no encontrado'], 404);
        }

        $submission = DB::table('McrSunatSubmission')
            ->where('McrDocumentID', $doc->McrDocumentID)
            ->orderByDesc('McrSunatSubmissionID')
            ->first();

        return response()->json(['data' => $this->documentView($doc, $submission)]);
    }

    public function consultarHistorialGuia(Request $request, string $ticket): JsonResponse
    {
        $submission = ApiScope::from($request)
            ->documents(DB::table('McrSunatSubmission as s')->join('McrDocument as d', 'd.McrDocumentID', '=', 's.McrDocumentID'), 'd.')
            ->where('s.McrTicket', $ticket)
            ->select('s.*')
            ->first();
        if (! $submission) {
            return response()->json(['message' => 'Ticket no encontrado'], 404);
        }

        return response()->json([
            'submission_id' => (int) $submission->McrSunatSubmissionID,
            'document_id' => (int) $submission->McrDocumentID,
            'ticket' => $submission->McrTicket,
            'status' => $submission->McrStatus,
            'error' => $submission->McrError,
        ]);
    }

    public function estadoEnvio(Request $request, int $submissionId): JsonResponse
    {
        $row = ApiScope::from($request)
            ->documents(DB::table('McrSunatSubmission as s')->join('McrDocument as d', 'd.McrDocumentID', '=', 's.McrDocumentID'), 'd.')
            ->where('s.McrSunatSubmissionID', $submissionId)
            ->select('s.*', 'd.McrDocumentType', 'd.McrSeriesCode', 'd.McrCorrelative', 'd.McrStateVersion', 'd.McrPdfPath', 'd.McrXmlPath', 'd.McrZipPath', 'd.McrCdrPath', 'd.McrDigestValue', 'd.McrSunatCode', 'd.McrSunatDescription', 'd.McrProcessingResult')
            ->first();
        if (! $row) {
            return response()->json(['message' => 'Envío no encontrado'], 404);
        }

        $fiscalResult = json_decode($row->McrProcessingResult ?? '{}', true) ?? [];

        return response()->json([
            'success' => true,
            'submission_id' => $row->McrSunatSubmissionID,
            'document_id' => $row->McrDocumentID,
            'state_version' => (int) $row->McrStateVersion,
            'status' => match ($row->McrStatus) {
                'reconciliation_pending' => 'processing',
                'manual_review' => 'failed',
                default => $row->McrStatus,
            },
            'recovery_status' => in_array($row->McrStatus, ['reconciliation_pending', 'manual_review'], true) ? $row->McrStatus : null,
            'ticket' => $row->McrTicket,
            'error' => $row->McrError,
            'sunat_code' => $row->McrSunatCode,
            'sunat_description' => $row->McrSunatDescription,
            'notes' => $fiscalResult['notes'] ?? [],
            'completed_at' => $row->McrCompletedAt,
            'document_number' => $row->McrSeriesCode ? $row->McrSeriesCode.'-'.$row->McrCorrelative : null,
            'digest_value' => $row->McrDigestValue ?? app(SignedXmlDigestValue::class)->extractFromStorage($row->McrXmlPath),
            'pdf_url' => $row->McrPdfPath ? url('/api/facturacion/archivo/pdf/'.basename($row->McrPdfPath)) : null,
            'xml_url' => $row->McrXmlPath ? url('/api/facturacion/archivo/xml/'.basename($row->McrXmlPath)) : null,
            'zip_url' => $row->McrZipPath ? url('/api/facturacion/archivo/zip/'.basename($row->McrZipPath)) : null,
            'cdr_url' => $row->McrCdrPath ? url('/api/facturacion/archivo/cdr/'.basename($row->McrCdrPath)) : null,
        ]);
    }

    private function documentView(object $doc, ?object $submission): array
    {
        $id = (int) $doc->McrDocumentID;

        return [
            'document_id' => $id,
            'submission_id' => $submission ? (int) $submission->McrSunatSubmissionID : null,
            'external_reference' => $doc->McrExternalReference,
            'document_type' => $doc->McrDocumentType,
            'operation_type' => $doc->McrOperationType ?? '0101',
            'series' => $doc->McrSeriesCode,
            'correlative' => (int) $doc->McrCorrelative,
            'document_number' => sprintf('%s-%08d', $doc->McrSeriesCode, (int) $doc->McrCorrelative),
            'issue_date' => $doc->McrIssueDate,
            'currency' => $doc->McrCurrencyCode,
            'payment_terms' => $doc->McrPaymentTerms ?? 'Contado',
            'customer_document_type' => $doc->McrCustomerDocumentType,
            'customer_document_number' => $doc->McrCustomerDocumentNumber,
            'customer_name' => $doc->McrCustomerName,
            'total_amount' => (float) $doc->McrTotalAmount,
            'status' => $doc->McrStatus,
            'state_version' => (int) $doc->McrStateVersion,
            'sunat_code' => $doc->McrSunatCode,
            'sunat_description' => $doc->McrSunatDescription,
            'ticket' => $submission?->McrTicket ?? $doc->McrSunatTicket,
            'digest_value' => $doc->McrDigestValue ?? app(SignedXmlDigestValue::class)->extractFromStorage($doc->McrXmlPath),
            'pdf_url' => $doc->McrPdfPath ? url("/api/facturacion/documents/{$id}/files/pdf") : null,
            'xml_url' => $doc->McrXmlPath ? url("/api/facturacion/documents/{$id}/files/xml") : null,
            'zip_url' => $doc->McrZipPath ? url("/api/facturacion/documents/{$id}/files/zip") : null,
            'cdr_url' => $doc->McrCdrPath ? url("/api/facturacion/documents/{$id}/files/cdr") : null,
        ];
    }
}
