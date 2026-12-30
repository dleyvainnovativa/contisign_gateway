<?php

namespace App\Services\Processing;

use App\Contracts\ContiSignClient;
use App\Enums\DocumentStatus;
use App\Models\Document;
use App\Models\DocumentAttempt;
use App\Services\Contisign\RegistrationOutcome;
use App\Services\Contisign\RegistrationRequest;
use App\Services\Contisign\RegistrationResult;
use App\Services\Documents\DocumentStateMachine;
use App\Services\Documents\DocumentStorageService;
use Illuminate\Support\Facades\Cache;

/*
|--------------------------------------------------------------------------
| RegistrationProcessor — register ONE document in ContiSign
|--------------------------------------------------------------------------
| Called by RegisterDocumentJob once concurrency slots are held. Guards with a
| per-document lock (so a document is never processed twice), moves it through
| uploading → awaiting_confirmation → (successful | retry_scheduled | failed |
| requires_review), logs a document_attempts row, and feeds the auto-pause
| failure tracker. Outcome mapping:
|   Success   → successful (+ external ids, registered_at)
|   Retryable → retry_scheduled (backoff) until max attempts, then failed
|   Permanent → failed
|   Ambiguous → requires_review  (NEVER auto-retried → no double registration)
*/
class RegistrationProcessor
{
    public function __construct(
        private readonly ContiSignClient $client,
        private readonly DocumentStateMachine $stateMachine,
        private readonly DocumentStorageService $storage,
        private readonly RetryPolicy $retry,
        private readonly EmergencyControls $controls,
    ) {}

    public function process(Document $document): void
    {
        $document->refresh();

        // Only act on documents that are actually due.
        if (! in_array($document->status, [
            DocumentStatus::Queued, DocumentStatus::RetryScheduled, DocumentStatus::Uploading,
        ], true)) {
            return;
        }

        // Distributed lock: prevent two workers processing the same document.
        $lock = Cache::lock("doc-lock:{$document->id}", 300);
        if (! $lock->get()) {
            return;
        }

        try {
            $attemptNo = $document->upload_attempts + 1;

            $this->stateMachine->transition(
                $document,
                DocumentStatus::Uploading,
                'Enviando a ContiSign',
                actor: 'worker',
                attributes: ['upload_attempts' => $attemptNo, 'next_retry_at' => null],
            );

            $attempt = $document->attempts()->create([
                'attempt_number' => $attemptNo,
                'step'           => 'register',
                'started_at'     => now(),
            ]);

            $result = $this->client->register($this->buildRequest($document));

            $this->applyResult($document, $result, $attempt);
        } finally {
            $lock->release();
        }
    }

    private function buildRequest(Document $document): RegistrationRequest
    {
        $absolute = $this->storage->absolutePath($document->storage_path);

        return new RegistrationRequest(
            documentUuid: $document->uuid,
            absoluteFilePath: $absolute,
            originalFilename: $document->original_filename,
            fileSize: (int) $document->file_size,
            mimeType: $document->mime_type,
            sha256: $document->sha256,
            pageCount: $document->page_count,
            contisignTemplateId: $document->template?->contisign_template_id,
            signers: [], // nom151 mode has no signers
            meta: ['document_name' => $document->original_filename],
        );
    }

    private function applyResult(Document $document, RegistrationResult $result, DocumentAttempt $attempt): void
    {
        $attempt->update([
            'outcome'              => $result->outcome->value,
            'http_status'          => $result->httpStatus,
            'external_document_id' => $result->externalDocumentId,
            'error_code'           => $result->errorCode,
            'error_message'        => $result->errorMessage,
            'step'                 => $result->step ?? $attempt->step,
            'finished_at'          => now(),
            'duration_ms'          => $attempt->started_at
                ? (int) abs(now()->diffInMilliseconds($attempt->started_at))
                : null,
        ]);

        match ($result->outcome) {
            RegistrationOutcome::Success   => $this->onSuccess($document, $result),
            RegistrationOutcome::Retryable => $this->onRetryable($document, $result),
            RegistrationOutcome::Permanent => $this->onPermanent($document, $result),
            RegistrationOutcome::Ambiguous => $this->onAmbiguous($document, $result),
        };
    }

    private function onSuccess(Document $document, RegistrationResult $result): void
    {
        $this->stateMachine->transition($document, DocumentStatus::AwaitingConfirmation, 'Enviado a ContiSign', actor: 'worker');

        $this->stateMachine->transition(
            $document,
            DocumentStatus::Successful,
            'Registro confirmado por ContiSign',
            actor: 'worker',
            attributes: [
                'external_document_id' => $result->externalDocumentId,
                'external_unikey'      => $result->externalUnikey,
                'external_contract_id' => $result->externalContractId,
                'external_person_id'   => $result->externalPersonId,
                'registered_at'        => now(),
                'last_error_code'      => null,
                'last_error_message'   => null,
                'next_retry_at'        => null,
            ],
        );

        $this->controls->recordSuccess();
    }

    private function onRetryable(Document $document, RegistrationResult $result): void
    {
        if ($this->retry->shouldRetry($document)) {
            $this->stateMachine->transition(
                $document,
                DocumentStatus::RetryScheduled,
                'Falla transitoria; reintento programado',
                context: ['code' => $result->errorCode],
                actor: 'worker',
                attributes: [
                    'next_retry_at'      => $this->retry->nextRetryAt($document),
                    'last_error_code'    => $result->errorCode,
                    'last_error_message' => $result->errorMessage,
                ],
            );
        } else {
            $this->fail($document, $result, 'Se agotaron los reintentos');
        }
        $this->controls->recordFailure();
    }

    private function onPermanent(Document $document, RegistrationResult $result): void
    {
        $this->fail($document, $result, 'Falla permanente en ContiSign');
        $this->controls->recordFailure();
    }

    private function onAmbiguous(Document $document, RegistrationResult $result): void
    {
        $this->stateMachine->transition(
            $document,
            DocumentStatus::RequiresReview,
            'Resultado ambiguo; requiere revisión manual',
            context: ['code' => $result->errorCode, 'step' => $result->step],
            actor: 'worker',
            attributes: [
                'last_error_code'    => $result->errorCode,
                'last_error_message' => $result->errorMessage,
                'next_retry_at'      => null,
            ],
        );
        $this->controls->recordFailure();
    }

    private function fail(Document $document, RegistrationResult $result, string $reason): void
    {
        $this->stateMachine->transition(
            $document,
            DocumentStatus::Failed,
            $reason,
            context: ['code' => $result->errorCode, 'step' => $result->step],
            actor: 'worker',
            attributes: [
                'last_error_code'    => $result->errorCode,
                'last_error_message' => $result->errorMessage,
                'next_retry_at'      => null,
            ],
        );
    }
}
