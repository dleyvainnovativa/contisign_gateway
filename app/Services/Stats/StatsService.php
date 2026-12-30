<?php

namespace App\Services\Stats;

use App\Contracts\ContiSignClient;
use App\Enums\DocumentStatus;
use App\Models\Agent;
use App\Models\Client;
use App\Models\Document;
use Illuminate\Support\Facades\Cache;

/*
|--------------------------------------------------------------------------
| StatsService — dashboard metrics for the admin panel and client portal
|--------------------------------------------------------------------------
| Every method accepts an optional Client to scope the figures, so the same
| code powers the global admin view and each client's portal (isolation is
| enforced by passing the authenticated user's client).
*/
class StatsService
{
    /** Headline counters + derived completion / speed / ETA. */
    public function metrics(?Client $client = null): array
    {
        $base = fn () => $this->scoped($client);

        $received       = $base()->count();
        $registered     = $base()->where('status', DocumentStatus::Successful->value)->count();
        $queued         = $base()->where('status', DocumentStatus::Queued->value)->count();
        $inFlight       = $base()->whereIn('status', [
            DocumentStatus::Uploading->value,
            DocumentStatus::AwaitingConfirmation->value,
            DocumentStatus::RetryScheduled->value,
        ])->count();
        $failed         = $base()->where('status', DocumentStatus::Failed->value)->count();
        $requiresReview = $base()->where('status', DocumentStatus::RequiresReview->value)->count();

        $pending = $queued + $inFlight;

        // Current speed: documents confirmed in the last 10 minutes, per minute.
        $recent = $base()
            ->where('status', DocumentStatus::Successful->value)
            ->where('registered_at', '>=', now()->subMinutes(10))
            ->count();
        $speed = round($recent / 10, 1);

        $completion = $received > 0 ? round($registered / $received * 100, 1) : 0.0;
        $etaMinutes = $speed > 0 ? (int) ceil($pending / $speed) : null;

        return compact(
            'received', 'registered', 'queued', 'inFlight', 'failed',
            'requiresReview', 'pending', 'speed', 'completion', 'etaMinutes',
        );
    }

    /** Successful registrations grouped by hour for the last 12 hours. */
    public function hourlySeries(?Client $client = null): array
    {
        $since = now()->subHours(11)->startOfHour();
        $rows = $this->scoped($client)
            ->where('status', DocumentStatus::Successful->value)
            ->where('registered_at', '>=', $since)
            ->get(['registered_at'])
            ->groupBy(fn (Document $d) => $d->registered_at?->format('Y-m-d H'))
            ->map->count();

        $series = [];
        for ($i = 0; $i < 12; $i++) {
            $slot = (clone $since)->addHours($i);
            $series[] = [
                'label' => $slot->format('H') . 'h',
                'count' => (int) ($rows[$slot->format('Y-m-d H')] ?? 0),
            ];
        }
        return $series;
    }

    /** Agent connectivity summary (+ the list for the panel). */
    public function agents(?Client $client = null): array
    {
        $query = Agent::query()->with('client');
        if ($client) {
            $query->where('client_id', $client->id);
        }
        $agents = $query->orderByDesc('last_heartbeat_at')->get();

        return [
            'list'    => $agents,
            'online'  => $agents->where('status', \App\Enums\AgentStatus::Online)->count(),
            'total'   => $agents->count(),
        ];
    }

    public function contiSignHealthy(): bool
    {
        return Cache::remember('gw:contisign_health', 60, function () {
            try {
                return app(ContiSignClient::class)->healthCheck();
            } catch (\Throwable) {
                return false;
            }
        });
    }

    private function scoped(?Client $client)
    {
        $q = Document::query();
        return $client ? $q->where('client_id', $client->id) : $q;
    }
}
