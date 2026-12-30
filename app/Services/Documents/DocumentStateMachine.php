<?php

namespace App\Services\Documents;

use App\Enums\DocumentStatus;
use App\Models\Document;
use App\Models\DocumentEvent;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/*
|--------------------------------------------------------------------------
| DocumentStateMachine — the ONLY place a document's status changes
|--------------------------------------------------------------------------
| Guards every transition against DocumentStatus::canTransitionTo(), updates
| the row and writes a document_events audit row — atomically. Pass extra
| column updates (external ids, error fields, timestamps) via $attributes.
*/
class DocumentStateMachine
{
    public function transition(
        Document $document,
        DocumentStatus $to,
        ?string $reason = null,
        array $context = [],
        ?string $actor = null,
        array $attributes = [],
    ): Document {
        $from = $document->status;

        if ($from === $to) {
            // Idempotent no-op transition still allows attribute updates.
            if ($attributes) {
                $document->forceFill($attributes)->save();
            }
            return $document;
        }

        if (! $from->canTransitionTo($to)) {
            throw new RuntimeException(
                "Illegal document transition {$from->value} → {$to->value} (doc {$document->uuid})."
            );
        }

        return DB::transaction(function () use ($document, $from, $to, $reason, $context, $actor, $attributes) {
            $document->forceFill(array_merge($attributes, ['status' => $to->value]))->save();

            DocumentEvent::create([
                'document_id' => $document->id,
                'from_status' => $from->value,
                'to_status'   => $to->value,
                'reason'      => $reason,
                'context'     => $context ?: null,
                'actor'       => $actor,
                'created_at'  => now(),
            ]);

            return $document;
        });
    }
}
