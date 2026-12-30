<?php

namespace Database\Factories;

use App\Models\Template;
use Illuminate\Database\Eloquent\Factories\Factory;

class TemplateFactory extends Factory
{
    protected $model = Template::class;

    public function definition(): array
    {
        return [
            'client_id'             => null,
            'name'                  => 'Plantilla ' . $this->faker->word(),
            'contisign_template_id' => (string) $this->faker->numberBetween(1000, 9999),
            'active'                => true,
        ];
    }
}
