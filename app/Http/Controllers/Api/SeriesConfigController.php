<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\McrDocument;
use App\Models\McrEstablishment;
use App\Models\McrSeries;
use App\Services\Auth\ApiScope;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

final class SeriesConfigController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $company = ApiScope::from($request)->company;

        $rows = McrSeries::where('McrCompanyConfigID', $company->getKey())
            ->where('SecStatus', true)
            ->orderBy('McrDocumentType')
            ->orderBy('McrSeriesCode')
            ->get();

        return response()->json(['data' => $rows->map(fn (McrSeries $s): array => $this->view($s))->values()]);
    }

    public function store(Request $request): JsonResponse
    {
        $company = ApiScope::from($request)->company;
        $data = $request->validate([
            'document_type' => ['required', Rule::in(['01', '03', '07', '08', '09', '31'])],
            'series_code' => ['required', 'string', 'size:4', 'regex:/^[A-Z0-9]{4}$/'],
            'next_correlative' => ['sometimes', 'integer', 'min:1', 'max:99999999'],
            'establishment_id' => ['nullable', 'integer', 'min:1'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        $seriesCode = strtoupper($data['series_code']);
        $this->assertPrefixMatchesType($data['document_type'], $seriesCode);

        $establishment = isset($data['establishment_id'])
            ? McrEstablishment::whereKey($data['establishment_id'])
                ->where('McrCompanyConfigID', $company->getKey())
                ->where('SecStatus', true)
                ->first()
            : McrEstablishment::where('McrCompanyConfigID', $company->getKey())
                ->where('McrIsDefault', true)
                ->where('McrIsActive', true)
                ->where('SecStatus', true)
                ->first();

        if (! $establishment) {
            abort(422, 'A valid active establishment is required for this company.');
        }

        $exists = McrSeries::where('McrCompanyConfigID', $company->getKey())
            ->where('McrDocumentType', $data['document_type'])
            ->where('McrSeriesCode', $seriesCode)
            ->exists();
        if ($exists) {
            abort(409, 'Series already exists for this company and document type.');
        }

        $series = McrSeries::create([
            'McrCompanyConfigID' => $company->getKey(),
            'McrEstablishmentID' => $establishment->getKey(),
            'McrDocumentType' => $data['document_type'],
            'McrSeriesCode' => $seriesCode,
            'McrNextCorrelative' => $data['next_correlative'] ?? 1,
            'McrIsActive' => $data['is_active'] ?? true,
            'SecStatus' => true,
            'CreateUserId' => 0,
            'CreateDate' => now(),
        ]);

        return response()->json(['data' => $this->view($series)], 201);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $company = ApiScope::from($request)->company;
        $series = McrSeries::whereKey($id)
            ->where('McrCompanyConfigID', $company->getKey())
            ->where('SecStatus', true)
            ->firstOrFail();

        $data = $request->validate([
            'next_correlative' => ['sometimes', 'integer', 'min:1', 'max:99999999'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        if (isset($data['next_correlative'])) {
            $maxIssued = (int) McrDocument::where('McrCompanyConfigID', $company->getKey())
                ->where('McrDocumentType', $series->McrDocumentType)
                ->where('McrSeriesCode', $series->McrSeriesCode)
                ->max('McrCorrelative');

            if ($maxIssued > 0 && $data['next_correlative'] <= $maxIssued) {
                abort(422, "next_correlative must be greater than the highest issued correlative ({$maxIssued}).");
            }
        }

        $updates = ['UpdateUserId' => 0, 'UpdateDate' => now()];
        if (array_key_exists('next_correlative', $data)) {
            $updates['McrNextCorrelative'] = $data['next_correlative'];
        }
        if (array_key_exists('is_active', $data)) {
            $updates['McrIsActive'] = $data['is_active'];
        }
        $series->update($updates);

        return response()->json(['data' => $this->view($series->fresh())]);
    }

    private function assertPrefixMatchesType(string $documentType, string $seriesCode): void
    {
        $valid = match ($documentType) {
            '01' => str_starts_with($seriesCode, 'F'),
            '03' => str_starts_with($seriesCode, 'B'),
            '07', '08' => str_starts_with($seriesCode, 'F') || str_starts_with($seriesCode, 'B'),
            '09' => str_starts_with($seriesCode, 'T'),
            '31' => str_starts_with($seriesCode, 'V'),
            default => false,
        };
        if (! $valid) {
            abort(422, "Series code {$seriesCode} has an invalid prefix for document type {$documentType}.");
        }
    }

    private function view(McrSeries $series): array
    {
        return [
            'id' => $series->getKey(),
            'company_id' => (int) $series->McrCompanyConfigID,
            'establishment_id' => $series->McrEstablishmentID ? (int) $series->McrEstablishmentID : null,
            'document_type' => $series->McrDocumentType,
            'series_code' => $series->McrSeriesCode,
            'next_correlative' => (int) $series->McrNextCorrelative,
            'is_active' => (bool) $series->McrIsActive,
        ];
    }
}
