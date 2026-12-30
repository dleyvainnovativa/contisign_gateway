<?php

namespace App\Services\Processing;

use App\Models\Document;
use Carbon\Carbon;

/*
|--------------------------------------------------------------------------
| RetryPolicy — exponential backoff with jitter
|--------------------------------------------------------------------------
| Per-client max attempts and base delay (client_settings) override the
| gateway defaults. Delay = base * 2^(attempt-1), capped, plus random jitter
| so retries from a burst of failures don't thunder together.
*/
class RetryPolicy
{
    public function maxAttempts(Document $document): int
    {
        return (int) ($document->client->settings?->max_retry_attempts
            ?? config('gateway.retry.max_attempts', 5));
    }

    public function shouldRetry(Document $document): bool
    {
        return $document->upload_attempts < $this->maxAttempts($document);
    }

    public function nextRetryAt(Document $document): Carbon
    {
        $base = (int) ($document->client->settings?->retry_base_seconds
            ?? config('gateway.retry.base_seconds', 30));
        $max  = (int) config('gateway.retry.max_seconds', 1800);

        $attempt = max(1, $document->upload_attempts);
        $delay   = min($max, (int) ($base * (2 ** ($attempt - 1))));
        $jitter  = random_int(0, max(1, $base));

        return now()->addSeconds($delay + $jitter);
    }
}
