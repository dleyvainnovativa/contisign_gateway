<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\AgentEventRequest;
use App\Models\Document;
use App\Models\DocumentEvent;
use Illuminate\Http\JsonResponse;

class AgentEventController extends Controller
{
    /** POST /api/v1/agent/events — batch of local agent events (errors, notices). */
    public function store(AgentEventRequest $request): JsonResponse
    {
        /** @var \App\Models\Agent $agent */
        $agent = $request->user();
        $recorded = 0;

        foreach ($request->validated()['events'] as $event) {
            // Attach to a document when one is referenced and belongs to the client.
            $documentId = null;
            if (! empty($event['document_uuid'])) {
                $documentId = Document::where('uuid', $event['document_uuid'])
                    ->where('client_id', $agent->client_id)
                    ->value('id');
            }

            if ($documentId) {
                DocumentEvent::create([
                    'document_id' => $documentId,
                    'from_status' => null,
                    'to_status'   => 'agent_event',
                    'reason'      => $event['type'],
                    'context'     => array_filter([
                        'message' => $event['message'] ?? null,
                        'context' => $event['context'] ?? null,
                        'agent'   => $agent->uuid,
                    ]),
                    'actor'       => 'agent:' . $agent->uuid,
                    'created_at'  => $event['occurred_at'] ?? now(),
                ]);
                $recorded++;
            } else {
                \Illuminate\Support\Facades\Log::info('Agent event', [
                    'agent' => $agent->uuid, 'event' => $event,
                ]);
            }
        }

        return response()->json(['recorded' => $recorded]);
    }
}
