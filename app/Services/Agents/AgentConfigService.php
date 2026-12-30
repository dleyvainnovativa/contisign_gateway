<?php

namespace App\Services\Agents;

use App\Models\Agent;

/*
|--------------------------------------------------------------------------
| AgentConfigService — assembles the versioned config an agent applies
|--------------------------------------------------------------------------
| The agent downloads the FULL config only when its applied version differs
| from config_version (the heartbeat tells it when to refresh). Folders and
| intervals come from agent_settings; processing limits from client_settings
| (shared by all the client's agents).
*/
class AgentConfigService
{
    public function forAgent(Agent $agent): array
    {
        $agent->loadMissing(['settings', 'client.settings']);
        $s = $agent->settings;
        $cs = $agent->client->settings;

        return [
            'config_version' => $s?->config_version ?? 0,
            'agent' => [
                'uuid' => $agent->uuid,
                'name' => $agent->name,
                'enabled' => $agent->enabled,
            ],
            'folders' => [
                'pending'    => $s?->pending_path,
                'processing' => $s?->processing_path,
                'successful' => $s?->successful_path,
                'error'      => $s?->error_path,
            ],
            'intervals' => [
                'scan_seconds'         => $s?->scan_interval ?? 30,
                'status_check_seconds' => $s?->status_check_interval ?? 60,
                'heartbeat_seconds'    => $s?->heartbeat_interval ?? 30,
            ],
            'limits' => [
                'max_concurrent_submissions' => $s?->max_concurrent_submissions ?? 2,
                'allowed_extensions' => $cs?->allowed_extensions ?? config('gateway.validation.allowed_extensions', ['pdf']),
                'max_file_mb'        => $cs?->max_file_mb ?? config('gateway.validation.max_file_mb', 15),
            ],
        ];
    }
}
