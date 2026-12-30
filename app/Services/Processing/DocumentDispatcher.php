<?php

namespace App\Services\Processing;

use App\Enums\DocumentStatus;
use App\Jobs\RegisterDocumentJob;
use App\Models\Client;
use App\Models\Document;
use App\Services\Settings\SettingsService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;

/*
|--------------------------------------------------------------------------
| DocumentDispatcher — picks eligible documents and enqueues them
|--------------------------------------------------------------------------
| Run every minute by gateway:dispatch. Enforces the per-minute RATE limits
| (global + per client) and fair, priority-ordered, round-robin scheduling
| across clients; respects processing hours, per-client pause, daily caps and
| the minimum interval between uploads. CONCURRENCY is enforced in the job
| (Semaphore); the dispatcher only governs the rate.
|
| Recovery: it reads straight from MySQL, so pending work survives a worker or
| cache loss — nothing to rebuild.
*/
class DocumentDispatcher
{
    public function __construct(private readonly SettingsService $settings) {}

    public function dispatch(): int
    {
        if (! $this->settings->processingEnabled()) {
            return 0;
        }

        $globalMax = $this->settings->maxUploadsPerMinute();
        $dispatched = 0;

        /** @var \Illuminate\Support\Collection<int,Client> $clients */
        $clients = Client::query()
            ->where('enabled', true)
            ->with('settings')
            ->get()
            ->filter(fn (Client $c) => ! $c->settings?->processing_paused && $this->withinHours($c))
            ->sortBy(fn (Client $c) => $c->settings?->priority ?? 100)
            ->values();

        // Preload each client's due-document id queue (bounded).
        $queues = [];
        foreach ($clients as $client) {
            $queues[$client->id] = $this->dueDocumentIds($client);
        }

        // Round-robin across clients until the global budget or work runs out.
        $progress = true;
        while ($progress) {
            $progress = false;

            foreach ($clients as $client) {
                if (RateLimiter::tooManyAttempts('gw:global', $globalMax)) {
                    return $dispatched;
                }

                $cs = $client->settings;
                $clientMax = (int) ($cs?->max_uploads_per_minute ?? 30);
                if (RateLimiter::tooManyAttempts("gw:client:{$client->id}", $clientMax)) {
                    continue;
                }
                if ($this->dailyCapReached($client)) {
                    continue;
                }
                if (! $this->minIntervalElapsed($client)) {
                    continue;
                }

                $id = array_shift($queues[$client->id]);
                if ($id === null) {
                    continue;
                }

                // Dedupe: don't re-dispatch a doc already queued this window.
                if (! Cache::add("dispatched:{$id}", 1, 300)) {
                    continue;
                }

                RateLimiter::hit('gw:global', 60);
                RateLimiter::hit("gw:client:{$client->id}", 60);
                $this->touchMinInterval($client);

                RegisterDocumentJob::dispatch($id);

                $dispatched++;
                $progress = true;
            }
        }

        return $dispatched;
    }

    /** Queued documents, plus retry_scheduled whose backoff has elapsed. */
    private function dueDocumentIds(Client $client): array
    {
        return Document::query()
            ->where('client_id', $client->id)
            ->where(function ($q) {
                $q->where('status', DocumentStatus::Queued->value)
                  ->orWhere(function ($q) {
                      $q->where('status', DocumentStatus::RetryScheduled->value)
                        ->whereNotNull('next_retry_at')
                        ->where('next_retry_at', '<=', now());
                  });
            })
            ->orderBy('created_at')
            ->limit(500)
            ->pluck('id')
            ->all();
    }

    private function withinHours(Client $client): bool
    {
        $s = $client->settings;
        if (! $s || ! $s->processing_hours_start || ! $s->processing_hours_end) {
            return true; // 24/7
        }
        $now   = now()->format('H:i');
        $start = Carbon::parse($s->processing_hours_start)->format('H:i');
        $end   = Carbon::parse($s->processing_hours_end)->format('H:i');

        return $start <= $end
            ? ($now >= $start && $now <= $end)      // same-day window
            : ($now >= $start || $now <= $end);     // overnight window
    }

    private function dailyCapReached(Client $client): bool
    {
        $cap = $client->settings?->max_daily_uploads;
        if (! $cap) {
            return false;
        }
        $today = Document::where('client_id', $client->id)
            ->where('status', DocumentStatus::Successful->value)
            ->whereDate('registered_at', today())
            ->count();

        return $today >= $cap;
    }

    private function minIntervalElapsed(Client $client): bool
    {
        $interval = (int) ($client->settings?->min_interval_seconds ?? 0);
        if ($interval <= 0) {
            return true;
        }
        $last = Cache::get("gw:last_dispatch:{$client->id}");
        return $last === null || abs(now()->diffInSeconds(Carbon::parse($last))) >= $interval;
    }

    private function touchMinInterval(Client $client): void
    {
        Cache::put("gw:last_dispatch:{$client->id}", now()->toIso8601String(), 3600);
    }
}
