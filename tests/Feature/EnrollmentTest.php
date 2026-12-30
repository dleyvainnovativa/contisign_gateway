<?php

use App\Models\Agent;
use App\Models\Client;
use App\Services\Agents\EnrollmentService;

beforeEach(function () {
    $this->client = Client::factory()->create();
});

it('exchanges a valid code for a token and config', function () {
    $code = app(EnrollmentService::class)->createCode($this->client)['code'];

    $this->postJson('/api/v1/agent/enroll', ['code' => $code, 'name' => 'Recepción'])
        ->assertCreated()
        ->assertJsonStructure(['agent_uuid', 'token', 'config' => ['config_version', 'folders', 'intervals']]);

    expect(Agent::where('client_id', $this->client->id)->count())->toBe(1);
});

it('rejects a reused code', function () {
    $code = app(EnrollmentService::class)->createCode($this->client)['code'];

    $this->postJson('/api/v1/agent/enroll', ['code' => $code])->assertCreated();
    $this->postJson('/api/v1/agent/enroll', ['code' => $code])->assertStatus(422);
});

it('rejects an expired code', function () {
    $result = app(EnrollmentService::class)->createCode($this->client);
    $result['enrollment']->update(['expires_at' => now()->subMinute()]);

    $this->postJson('/api/v1/agent/enroll', ['code' => $result['code']])->assertStatus(422);
});
