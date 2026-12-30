<?php

namespace Database\Factories;

use App\Enums\DocumentStatus;
use App\Models\Client;
use App\Models\Document;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

class DocumentFactory extends Factory
{
    protected $model = Document::class;

    public function definition(): array
    {
        return [
            'uuid'              => (string) Str::uuid(),
            'client_id'         => Client::factory(),
            'agent_id'          => null,
            'template_id'       => null,
            'original_filename' => $this->faker->lexify('EXP-?????.pdf'),
            'storage_path'      => 'client/1/2026/01/01/aa/' . Str::uuid() . '.pdf',
            'mime_type'         => 'application/pdf',
            'file_size'         => $this->faker->numberBetween(1000, 500000),
            'sha256'            => hash('sha256', (string) Str::uuid()),
            'page_count'        => $this->faker->numberBetween(1, 20),
            'status'            => DocumentStatus::Queued->value,
            'upload_attempts'   => 0,
            'received_at'       => now(),
        ];
    }

    public function status(DocumentStatus $status): static
    {
        return $this->state(fn () => ['status' => $status->value]);
    }
}
