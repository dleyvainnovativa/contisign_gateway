<?php

namespace App\Jobs;

use App\Models\Document;
use App\Services\Processing\RegistrationProcessor;
use App\Services\Processing\Semaphore;
use App\Services\Settings\SettingsService;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;

/*
|--------------------------------------------------------------------------
| RegisterDocumentJob — one document's ContiSign registration
|--------------------------------------------------------------------------
| Dispatched by gateway:dispatch for an eligible document. Acquires a global
| and a per-client concurrency slot (counting Semaphore); if none is free it
| releases itself back to the queue to try again shortly, rather than blocking
| a worker. ShouldBeUnique keeps duplicate jobs for the same document out.
|
| Document-level retries are managed by RegistrationProcessor/RetryPolicy, not
| by job retries — so $tries is only generous enough to absorb concurrency
| waits, and real code errors fail fast via $maxExceptions.
*/
class RegisterDocumentJob implements ShouldQueue, ShouldBeUnique
{
    use Queueable;

    public int $tries = 50;
    public int $maxExceptions = 3;
    public int $timeout = 120;

    public function __construct(public int $documentId) {}

    public function uniqueId(): string
    {
        return (string) $this->documentId;
    }

    public function uniqueFor(): int
    {
        return 300;
    }

    public function handle(RegistrationProcessor $processor, Semaphore $sem, SettingsService $settings): void
    {
        $document = Document::with('client.settings', 'template')->find($this->documentId);
        if (! $document) {
            return;
        }

        // Clear the dispatcher's dedupe marker now that we're actually running.
        Cache::forget("dispatched:{$this->documentId}");

        // Honour a late global pause.
        if (! $settings->processingEnabled()) {
            $this->release(30);
            return;
        }

        $globalSlot = $sem->acquire('global', $settings->maxConcurrentUploads());
        if ($globalSlot === null) {
            $this->release(15);
            return;
        }

        $clientMax  = (int) ($document->client->settings?->max_concurrent_uploads ?? 4);
        $clientSlot = $sem->acquire("client:{$document->client_id}", $clientMax);
        if ($clientSlot === null) {
            $sem->release('global', $globalSlot);
            $this->release(15);
            return;
        }

        try {
            $processor->process($document);
        } finally {
            $sem->release("client:{$document->client_id}", $clientSlot);
            $sem->release('global', $globalSlot);
        }
    }
}
