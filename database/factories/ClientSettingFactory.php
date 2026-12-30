<?php

namespace Database\Factories;

use App\Models\Client;
use App\Models\ClientSetting;
use Illuminate\Database\Eloquent\Factories\Factory;

class ClientSettingFactory extends Factory
{
    protected $model = ClientSetting::class;

    public function definition(): array
    {
        return [
            'client_id'                => Client::factory(),
            'assigned_template_id'     => null,
            'max_uploads_per_minute'   => 60,
            'min_interval_seconds'     => 0,
            'max_concurrent_uploads'   => 4,
            'max_daily_uploads'        => null,
            'max_file_mb'              => 15,
            'max_pages'                => 100,
            'reject_duplicate_content' => false,
            'max_retry_attempts'       => 5,
            'retry_base_seconds'       => 30,
            'priority'                 => 100,
            'processing_paused'        => false,
        ];
    }
}
