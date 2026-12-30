<?php

use App\Models\Client;
use App\Models\ClientSetting;
use App\Services\Processing\EmergencyControls;
use App\Services\Settings\SettingsService;

it('auto-pauses global processing after the failure threshold', function () {
    config()->set('gateway.auto_pause.failure_threshold', 3);

    $controls = app(EmergencyControls::class);
    $settings = app(SettingsService::class);

    expect($settings->processingEnabled())->toBeTrue();

    $controls->recordFailure();
    $controls->recordFailure();
    expect($settings->processingEnabled())->toBeTrue();

    $controls->recordFailure(); // trips the threshold

    expect($settings->processingEnabled())->toBeFalse();
});

it('pauses and resumes a single client', function () {
    $client = Client::factory()->create();
    ClientSetting::factory()->for($client)->create();
    $controls = app(EmergencyControls::class);

    $controls->pauseClient($client);
    expect($client->settings()->first()->processing_paused)->toBeTrue();

    $controls->resumeClient($client);
    expect($client->settings()->first()->processing_paused)->toBeFalse();
});

it('records an audit entry for control actions', function () {
    app(EmergencyControls::class)->pauseReception();
    $this->assertDatabaseHas('audit_logs', ['action' => 'reception.pause']);
});
