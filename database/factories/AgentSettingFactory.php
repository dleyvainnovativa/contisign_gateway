<?php

namespace Database\Factories;

use App\Models\Agent;
use App\Models\AgentSetting;
use Illuminate\Database\Eloquent\Factories\Factory;

class AgentSettingFactory extends Factory
{
    protected $model = AgentSetting::class;

    public function definition(): array
    {
        return [
            'agent_id'                   => Agent::factory(),
            'pending_path'               => 'D:\\Documents\\Pending',
            'processing_path'            => 'D:\\Documents\\Processing',
            'successful_path'            => 'D:\\Documents\\Successful',
            'error_path'                 => 'D:\\Documents\\Errors',
            'scan_interval'              => 30,
            'status_check_interval'      => 60,
            'heartbeat_interval'         => 30,
            'max_concurrent_submissions' => 2,
            'enabled'                    => true,
            'config_version'             => 1,
        ];
    }
}
