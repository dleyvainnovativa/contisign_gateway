<?php

namespace Database\Factories;

use App\Enums\AgentStatus;
use App\Models\Agent;
use App\Models\Client;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

class AgentFactory extends Factory
{
    protected $model = Agent::class;

    public function definition(): array
    {
        return [
            'uuid'      => (string) Str::uuid(),
            'client_id' => Client::factory(),
            'name'      => 'Agente ' . $this->faker->word(),
            'status'    => AgentStatus::Online->value,
            'enabled'   => true,
        ];
    }

    public function disabled(): static
    {
        return $this->state(fn () => ['enabled' => false, 'status' => AgentStatus::Disabled->value]);
    }
}
