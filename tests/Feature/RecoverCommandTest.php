<?php

use App\Enums\DocumentStatus;
use App\Models\Document;
use Illuminate\Support\Facades\Artisan;

it('routes crashed in-flight documents to requires_review', function () {
    $doc = Document::factory()->create(['status' => DocumentStatus::Uploading->value]);
    // Simulate a worker that died 30 minutes ago.
    Document::where('id', $doc->id)->update(['updated_at' => now()->subMinutes(30)]);

    Artisan::call('gateway:recover', ['--minutes' => 15]);

    expect($doc->refresh()->status)->toBe(DocumentStatus::RequiresReview);
});

it('leaves fresh in-flight documents alone', function () {
    $doc = Document::factory()->create(['status' => DocumentStatus::Uploading->value]);

    Artisan::call('gateway:recover', ['--minutes' => 15]);

    expect($doc->refresh()->status)->toBe(DocumentStatus::Uploading);
});
