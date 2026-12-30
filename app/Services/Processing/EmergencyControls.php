<?php

namespace App\Services\Processing;

use App\Models\Client;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Settings\SettingsService;
use Illuminate\Support\Facades\Cache;

/*
|--------------------------------------------------------------------------
| EmergencyControls — the three independent operational switches + auto-pause
|--------------------------------------------------------------------------
|   1. Global processing pause  — stops all uploads to ContiSign.
|   2. Per-client processing pause — stops one client, others unaffected.
|   3. Document reception pause — stops accepting new submissions.
| In-flight work is allowed to finish (we never kill a request that may have
| already registered a document). Also tracks a failure streak and trips an
| automatic global pause when the configured threshold is reached.
*/
class EmergencyControls
{
    private const FAIL_KEY = 'gw:failure_streak';

    public function __construct(
        private readonly SettingsService $settings,
        private readonly AuditLogger $audit,
    ) {}

    /* ---- Global processing ---- */

    public function pauseGlobalProcessing(?User $user = null): void
    {
        $this->settings->set('processing_enabled', false);
        $this->audit->log('processing.pause', null, [], $user);
    }

    public function resumeGlobalProcessing(?User $user = null): void
    {
        $this->settings->set('processing_enabled', true);
        $this->clearFailureStreak();
        $this->audit->log('processing.resume', null, [], $user);
    }

    public function emergencyStop(?User $user = null): void
    {
        $this->settings->set('emergency_stop', true);
        $this->audit->log('processing.emergency_stop', null, [], $user);
    }

    public function clearEmergencyStop(?User $user = null): void
    {
        $this->settings->set('emergency_stop', false);
        $this->audit->log('processing.emergency_clear', null, [], $user);
    }

    /* ---- Reception ---- */

    public function pauseReception(?User $user = null): void
    {
        $this->settings->set('reception_enabled', false);
        $this->audit->log('reception.pause', null, [], $user);
    }

    public function resumeReception(?User $user = null): void
    {
        $this->settings->set('reception_enabled', true);
        $this->audit->log('reception.resume', null, [], $user);
    }

    /* ---- Per-client ---- */

    public function pauseClient(Client $client, ?User $user = null): void
    {
        $client->settings()->update(['processing_paused' => true]);
        $this->audit->log('client.pause', $client, [], $user);
    }

    public function resumeClient(Client $client, ?User $user = null): void
    {
        $client->settings()->update(['processing_paused' => false]);
        $this->audit->log('client.resume', $client, [], $user);
    }

    /* ---- Automatic suspension on failure threshold ---- */

    public function recordFailure(): void
    {
        $window    = (int) config('gateway.auto_pause.window_minutes', 5);
        $threshold = (int) config('gateway.auto_pause.failure_threshold', 25);

        $count = (int) Cache::get(self::FAIL_KEY, 0) + 1;
        Cache::put(self::FAIL_KEY, $count, now()->addMinutes($window));

        if ($count >= $threshold && $this->settings->processingEnabled()) {
            $this->settings->set('processing_enabled', false);
            $this->clearFailureStreak();
            $this->audit->log('system.autopause', null, [
                'failures'  => $count,
                'window_min' => $window,
            ], null);
        }
    }

    public function recordSuccess(): void
    {
        $this->clearFailureStreak();
    }

    private function clearFailureStreak(): void
    {
        Cache::forget(self::FAIL_KEY);
    }
}
