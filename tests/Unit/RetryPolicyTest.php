<?php

use App\Models\Client;
use App\Models\ClientSetting;
use App\Models\Document;
use App\Services\Processing\RetryPolicy;

function docWithAttempts(int $attempts): Document
{
    $client = Client::factory()->create();
    ClientSetting::factory()->for($client)->create(['max_retry_attempts' => 3, 'retry_base_seconds' => 30]);
    return Document::factory()->for($client)->create(['upload_attempts' => $attempts]);
}

it('stops retrying once max attempts is reached', function () {
    $policy = new RetryPolicy();
    expect($policy->shouldRetry(docWithAttempts(2)))->toBeTrue()
        ->and($policy->shouldRetry(docWithAttempts(3)))->toBeFalse();
});

it('backs off exponentially', function () {
    $policy = new RetryPolicy();
    $first = now()->diffInSeconds($policy->nextRetryAt(docWithAttempts(1)));
    $third = now()->diffInSeconds($policy->nextRetryAt(docWithAttempts(3)));
    expect($third)->toBeGreaterThan($first);
});
