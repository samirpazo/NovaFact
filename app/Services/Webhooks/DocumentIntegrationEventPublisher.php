<?php

namespace App\Services\Webhooks;

use App\Enums\DocumentIntegrationEvent;
use App\Enums\DocumentState;
use App\Models\McrDocument;
use App\Services\Facturacion\SignedXmlDigestValue;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class DocumentIntegrationEventPublisher
{
    public function __construct(private SignedXmlDigestValue $signedXmlDigestValue) {}

    public function publish(McrDocument $document, int $submissionId, DocumentState $state, int $stateVersion): ?string
    {
        $type = DocumentIntegrationEvent::fromState($state);
        if ($type === null || $document->McrApiClientID === null) {
            return null;
        }
        $occurredAt = now();
        $eventId = (string) Str::uuid();
        $payload = [
            'event_id' => $eventId, 'event_type' => $type->value, 'event_version' => 1,
            'occurred_at' => $occurredAt->toIso8601String(), 'client_id' => (int) $document->McrApiClientID,
            'company_id' => (int) $document->McrCompanyConfigID, 'state_version' => $stateVersion,
            'data' => [
                'document_id' => $document->getKey(), 'submission_id' => $submissionId,
                'external_reference' => $document->McrExternalReference, 'document_type' => $document->McrDocumentType,
                'series' => $document->McrSeriesCode, 'correlative' => (int) $document->McrCorrelative,
                'number' => $document->McrSeriesCode.'-'.$document->McrCorrelative, 'status' => $state->value,
                'establishment' => [
                    'external_code' => $document->McrEstablishmentSnapshot['external_code'] ?? null,
                    'sunat_code' => $document->McrEstablishmentSnapshot['sunat_code'] ?? null,
                    'name' => $document->McrEstablishmentSnapshot['name'] ?? null,
                ],
                'sunat_code' => $document->McrSunatCode, 'message' => $this->sanitize($document->McrSunatDescription),
                'digest_value' => $document->McrDigestValue ?? $this->signedXmlDigestValue->extractFromStorage($document->McrXmlPath),
                'artifacts' => ['pdf' => (bool) $document->McrPdfPath, 'xml' => (bool) $document->McrXmlPath,
                    'cdr' => (bool) $document->McrCdrPath, 'ticket' => (bool) $document->McrSunatTicket],
            ],
        ];
        if ($state === DocumentState::VoidAccepted) {
            $operation = DB::table('fiscal_operations as o')->join('fiscal_operation_items as i', 'i.operation_id', '=', 'o.id')
                ->where('i.document_id', $document->getKey())->where('o.client_id', $document->McrApiClientID)
                ->where('o.company_id', $document->McrCompanyConfigID)->where('o.kind', 'void')->where('o.state', 'accepted')
                ->orderByDesc('o.id')->first(['o.id', 'o.protocol', 'o.ticket', 'o.xml_path', 'o.cdr_path']);
            if ($operation) {
                $payload['data']['fiscal_operation'] = ['operation_id' => (int) $operation->id, 'protocol' => $operation->protocol,
                    'ticket' => $operation->ticket,
                    'xml_url' => $operation->xml_path ? url('/api/facturacion/operations/'.$operation->id.'/files/xml') : null,
                    'cdr_url' => $operation->cdr_path ? url('/api/facturacion/operations/'.$operation->id.'/files/cdr') : null];
            }
        }
        $body = json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        $inserted = DB::table('McrOutboxEvent')->insertOrIgnore([
            'McrOutboxEventID' => $eventId, 'McrDocumentID' => $document->getKey(), 'McrSunatSubmissionID' => $submissionId,
            'McrApiClientID' => $document->McrApiClientID, 'McrCompanyConfigID' => $document->McrCompanyConfigID,
            'McrEventType' => $type->value, 'McrEventVersion' => 1, 'McrStateVersion' => $stateVersion,
            'McrDeduplicationKey' => $document->getKey().':'.$submissionId.':'.$type->value.':'.$stateVersion,
            'McrPayload' => $body, 'McrPayloadBody' => $body, 'McrOccurredAt' => $occurredAt,
        ]);

        return $inserted === 1 ? $eventId : null;
    }

    private function sanitize(?string $message): ?string
    {
        if ($message === null) {
            return null;
        }

        return mb_substr(strip_tags($message), 0, 500);
    }
}
