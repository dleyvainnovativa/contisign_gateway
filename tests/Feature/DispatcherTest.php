<?php

use App\Enums\DocumentStatus;
use App\Jobs\RegisterDocumentJob;
use App\Models\Client;
use App\Models\ClientSetting;
use App\Models\Document;
use App\Services\Processing\DocumentDispatcher;
use Illuminate\Support\Facades\Queue;

it('respects the per-client per-minute rate limit', function () {
    Queue::fake();

    $client = Client::factory()->create();
    ClientSetting::factory()->for($client)->create(['max_uploads_per_minute' => 5]);
    Document::factory()->count(10)->for($client)->create(['status' => DocumentStatus::Queued->value]);

    $dispatched = app(DocumentDispatcher::class)->dispatch();

    expect($dispatched)->toBe(5);
    Queue::assertPushed(RegisterDocumentJob::class, 5);
});

it('does not dispatch when global processing is paused', function () {
    Queue::fake();
    app(\App\Services\Settings\SettingsService::class)->set('processing_enabled', false);

    $client = Client::factory()->create();
    ClientSetting::factory()->for($client)->create();
    Document::factory()->count(3)->for($client)->create(['status' => DocumentStatus::Queued->value]);

    expect(app(DocumentDispatcher::class)->dispatch())->toBe(0);
    Queue::assertNothingPushed();
});
