<?php

namespace App\Services\Agents;

use App\Enums\AgentStatus;
use App\Models\Agent;
use App\Models\AgentHeartbeat;
use App\Services\Settings\SettingsService;

/*
|--------------------------------------------------------------------------
| HeartbeatService — record heartbeats, derive status, answer the agent
|--------------------------------------------------------------------------
| Records the heartbeat, refreshes the agent's cheap snapshot (for the panel),
| derives its status, and returns the control response the agent acts on:
| whether it's enabled, the latest config version, whether to refresh config,
| whether reception is open, and whether it should temporarily stop submitting.
*/
class HeartbeatService
{
    public function __construct(private readonly SettingsService $settings) {}

    public function record(Agent $agent, array $payload): array
    {
        $agent->loadMissing(['settings', 'client.settings']);

        AgentHeartbeat::create([
            'agent_id'              => $agent->id,
            'app_version'           => $payload['app_version'] ?? null,
            'config_version'        => $payload['applied_config_version'] ?? null,
            'reported_status'       => $payload['status'] ?? null,
            'pending_local_files'   => $payload['pending_local_files'] ?? 0,
            'awaiting_result_files' => $payload['awaiting_result_files'] ?? 0,
            'available_disk_bytes'  => $payload['available_disk_bytes'] ?? null,
            'folders_accessible'    => $payload['folders_accessible'] ?? true,
            'uptime_seconds'        => $payload['uptime_seconds'] ?? null,
            'recent_errors'         => $payload['recent_errors'] ?? null,
            'received_at'           => now(),
        ]);

        $shouldPause = $this->shouldPause($agent);
        $status = $this->deriveStatus($agent, $shouldPause);

        $agent->forceFill([
            'app_version'            => $payload['app_version'] ?? $agent->app_version,
            'hostname'               => $payload['hostname'] ?? $agent->hostname,
            'applied_config_version' => $payload['applied_config_version'] ?? $agent->applied_config_version,
            'pending_local_files'    => $payload['pending_local_files'] ?? 0,
            'awaiting_result_files'  => $payload['awaiting_result_files'] ?? 0,
            'available_disk_bytes'   => $payload['available_disk_bytes'] ?? null,
            'last_heartbeat_at'      => now(),
            'status'                 => $status->value,
        ])->save();

        $latestVersion = $agent->settings?->config_version ?? 0;
        $appliedVersion = (int) ($payload['applied_config_version'] ?? $agent->applied_config_version);

        return [
            'enabled'              => $agent->enabled,
            'latest_config_version' => $latestVersion,
            'needs_config_refresh' => $appliedVersion !== $latestVersion,
            'reception_enabled'    => $this->settings->receptionEnabled(),
            'should_pause'         => $shouldPause,
        ];
    }

    private function shouldPause(Agent $agent): bool
    {
        if (! $this->settings->processingEnabled()) {
            return true;
        }
        if ($agent->client->settings?->processing_paused) {
            return true;
        }
        return false;
    }

    private function deriveStatus(Agent $agent, bool $shouldPause): AgentStatus
    {
        if (! $agent->enabled) {
            return AgentStatus::Disabled;
        }
        if ($shouldPause) {
            return AgentStatus::Paused;
        }
        return AgentStatus::Online;
    }
}
