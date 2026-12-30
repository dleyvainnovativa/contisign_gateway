<?php

use App\Enums\DocumentStatus;
use App\Models\Client;
use App\Models\ClientSetting;
use App\Models\Document;
use App\Models\Template;
use App\Services\Processing\RegistrationProcessor;

function queuedDoc(string $filename): Document
{
    $client = Client::factory()->create();
    $template = Template::factory()->for($client)->create();
    ClientSetting::factory()->for($client)->create(['assigned_template_id' => $template->id]);

    return Document::factory()->for($client)->create([
        'status'            => DocumentStatus::Queued->value,
        'original_filename' => $filename,
        'template_id'       => $template->id,
    ]);
}

it('marks a document successful on a clean ContiSign result (mock)', function () {
    $doc = queuedDoc('EXP-OK.pdf');

    app(RegistrationProcessor::class)->process($doc);

    $doc->refresh();
    expect($doc->status)->toBe(DocumentStatus::Successful)
        ->and($doc->external_document_id)->toStartWith('CS-MOCK-')
        ->and($doc->registered_at)->not->toBeNull();
});

it('schedules a retry on a transient failure', function () {
    $doc = queuedDoc('EXP-RETRY.pdf');

    app(RegistrationProcessor::class)->process($doc);

    $doc->refresh();
    expect($doc->status)->toBe(DocumentStatus::RetryScheduled)
        ->and($doc->next_retry_at)->not->toBeNull();
});

it('fails permanently on a permanent error', function () {
    $doc = queuedDoc('EXP-FAIL.pdf');
    app(RegistrationProcessor::class)->process($doc);
    expect($doc->refresh()->status)->toBe(DocumentStatus::Failed);
});

it('routes an ambiguous outcome to review and never auto-retries', function () {
    $doc = queuedDoc('EXP-AMBIG.pdf');
    app(RegistrationProcessor::class)->process($doc);

    $doc->refresh();
    expect($doc->status)->toBe(DocumentStatus::RequiresReview)
        ->and($doc->next_retry_at)->toBeNull();
});

it('writes an attempt row for every try', function () {
    $doc = queuedDoc('EXP-OK.pdf');
    app(RegistrationProcessor::class)->process($doc);
    expect($doc->attempts()->count())->toBe(1);
});
