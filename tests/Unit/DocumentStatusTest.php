<?php

use App\Enums\DocumentStatus;

it('allows the normal happy-path transitions', function () {
    expect(DocumentStatus::Received->canTransitionTo(DocumentStatus::Validating))->toBeTrue()
        ->and(DocumentStatus::Validating->canTransitionTo(DocumentStatus::Queued))->toBeTrue()
        ->and(DocumentStatus::Queued->canTransitionTo(DocumentStatus::Uploading))->toBeTrue()
        ->and(DocumentStatus::Uploading->canTransitionTo(DocumentStatus::AwaitingConfirmation))->toBeTrue()
        ->and(DocumentStatus::AwaitingConfirmation->canTransitionTo(DocumentStatus::Successful))->toBeTrue();
});

it('forbids illegal jumps', function () {
    expect(DocumentStatus::Successful->canTransitionTo(DocumentStatus::Queued))->toBeFalse()
        ->and(DocumentStatus::Received->canTransitionTo(DocumentStatus::Successful))->toBeFalse()
        ->and(DocumentStatus::Cancelled->canTransitionTo(DocumentStatus::Queued))->toBeFalse();
});

it('routes failures and reviews correctly', function () {
    expect(DocumentStatus::Uploading->canTransitionTo(DocumentStatus::RetryScheduled))->toBeTrue()
        ->and(DocumentStatus::Uploading->canTransitionTo(DocumentStatus::RequiresReview))->toBeTrue()
        ->and(DocumentStatus::Failed->canTransitionTo(DocumentStatus::Queued))->toBeTrue(); // manual retry
});

it('knows terminal states', function () {
    expect(DocumentStatus::Successful->isTerminal())->toBeTrue()
        ->and(DocumentStatus::Failed->isTerminal())->toBeTrue()
        ->and(DocumentStatus::Queued->isTerminal())->toBeFalse();
});
