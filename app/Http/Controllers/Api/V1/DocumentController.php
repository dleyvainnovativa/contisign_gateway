<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\AcknowledgeRequest;
use App\Http\Requests\Api\DocumentStatusRequest;
use App\Http\Requests\Api\StoreDocumentRequest;
use App\Models\Document;
use App\Services\Documents\DocumentStorageService;
use App\Services\Documents\ReceptionService;
use App\Services\Settings\SettingsService;
use Illuminate\Http\JsonResponse;

class DocumentController extends Controller
{
    public function __construct(
        private readonly ReceptionService $reception,
        private readonly SettingsService $settings,
        private readonly DocumentStorageService $storage,
    ) {}

    /** POST /api/v1/documents — receive one document (idempotent on uuid). */
    public function store(StoreDocumentRequest $request): JsonResponse
    {
        /** @var \App\Models\Agent $agent */
        $agent = $request->user();

        // Reception kill switch + storage backpressure.
        if (! $this->settings->receptionEnabled()) {
            return response()->json(['message' => 'La recepción de documentos está pausada.'], 503);
        }
        if (! $this->storage->hasCapacity()) {
            return response()->json(['message' => 'Almacenamiento casi lleno; recepción detenida.'], 507);
        }

        $result = $this->reception->receive($agent, $request->validated(), $request->file('file'));
        $document = $result['document'];

        return response()->json([
            'uuid'                 => $document->uuid,
            'tracking_id'          => $document->id,
            'status'               => $document->status->value,
            'duplicate'            => $result['duplicate'],
            'external_document_id' => $document->external_document_id,
            'rejected_reason'      => $document->rejected_reason,
            'received_at'          => optional($document->received_at)->toIso8601String(),
        ], $result['duplicate'] ? 200 : 201);
    }

    /** POST /api/v1/documents/status — bounded batch status lookup. */
    public function status(DocumentStatusRequest $request): JsonResponse
    {
        /** @var \App\Models\Agent $agent */
        $agent = $request->user();

        $documents = Document::where('client_id', $agent->client_id)
            ->whereIn('uuid', $request->validated()['uuids'])
            ->get(['uuid', 'status', 'external_document_id', 'last_error_code', 'rejected_reason', 'registered_at']);

        $results = $documents->map(fn (Document $d) => [
            'uuid'                 => $d->uuid,
            'status'               => $d->status->value,
            'external_document_id' => $d->external_document_id,
            'error_code'           => $d->last_error_code,
            'rejected_reason'      => $d->rejected_reason,
            'registered_at'        => optional($d->registered_at)->toIso8601String(),
        ])->values();

        return response()->json(['results' => $results]);
    }

    /** POST /api/v1/documents/acknowledge — agent confirms local archival. */
    public function acknowledge(AcknowledgeRequest $request): JsonResponse
    {
        /** @var \App\Models\Agent $agent */
        $agent = $request->user();
        $acked = 0;

        foreach ($request->validated()['acknowledgements'] as $ack) {
            $document = Document::where('uuid', $ack['uuid'])
                ->where('client_id', $agent->client_id)
                ->first();
            if (! $document) {
                continue;
            }

            if ($ack['result'] === 'archived') {
                $document->forceFill(['archived_at' => now()])->save();
            } else {
                // archive_failed: record for operator visibility; file stays put.
                $document->events()->create([
                    'from_status' => null,
                    'to_status'   => 'archive_failed',
                    'reason'      => $ack['detail'] ?? 'El agente no pudo archivar el documento.',
                    'actor'       => 'agent:' . $agent->uuid,
                    'created_at'  => now(),
                ]);
            }
            $acked++;
        }

        return response()->json(['acknowledged' => $acked]);
    }
}
