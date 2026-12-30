<?php

namespace App\Enums;

/*
|--------------------------------------------------------------------------
| DocumentStatus — central server document state machine
|--------------------------------------------------------------------------
| MySQL is the authoritative source of document state. Transitions are
| written through DocumentStateMachine, which records a document_events row
| for every change. A successful reception (received) is NOT the same as a
| successful ContiSign registration (successful).
*/
enum DocumentStatus: string
{
    case Received             = 'received';              // stored + metadata saved
    case Validating           = 'validating';            // server-side validation running
    case Queued               = 'queued';                // validated, awaiting a worker
    case Uploading            = 'uploading';             // worker is calling ContiSign
    case AwaitingConfirmation = 'awaiting_confirmation'; // sent, confirming result
    case RetryScheduled       = 'retry_scheduled';       // transient failure, backoff set
    case Successful           = 'successful';             // confirmed registered by ContiSign
    case Failed               = 'failed';                // permanently failed
    case RequiresReview       = 'requires_review';       // ambiguous outcome, needs a human
    case Cancelled            = 'cancelled';             // cancelled by an operator

    /** Terminal states never transition on their own again. */
    public function isTerminal(): bool
    {
        return in_array($this, [self::Successful, self::Failed, self::Cancelled], true);
    }

    /** States a worker may still pick up or retry. */
    public function isInFlight(): bool
    {
        return in_array($this, [
            self::Queued, self::Uploading, self::AwaitingConfirmation, self::RetryScheduled,
        ], true);
    }

    /** Allowed next states (guards DocumentStateMachine). */
    public function canTransitionTo(self $next): bool
    {
        return in_array($next, match ($this) {
            self::Received             => [self::Validating, self::Cancelled],
            self::Validating           => [self::Queued, self::Failed, self::RequiresReview, self::Cancelled],
            self::Queued               => [self::Uploading, self::Cancelled],
            self::Uploading            => [self::AwaitingConfirmation, self::RetryScheduled, self::Failed, self::RequiresReview],
            self::AwaitingConfirmation => [self::Successful, self::RetryScheduled, self::Failed, self::RequiresReview],
            self::RetryScheduled       => [self::Queued, self::Uploading, self::Cancelled, self::Failed],
            self::RequiresReview       => [self::Queued, self::Failed, self::Cancelled, self::Successful],
            self::Failed               => [self::Queued], // manual retry
            self::Successful           => [],
            self::Cancelled            => [],
        }, true);
    }

    /** CSS pill modifier for the panels (green|amber|blue|red|''). */
    public function pillClass(): string
    {
        return match ($this) {
            self::Successful                                  => 'green',
            self::Uploading, self::AwaitingConfirmation        => 'blue',
            self::Received, self::Validating, self::Queued, self::RetryScheduled => 'amber',
            self::Failed, self::RequiresReview                 => 'red',
            self::Cancelled                                    => '',
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::Received             => 'Recibido',
            self::Validating           => 'Validando',
            self::Queued               => 'En cola',
            self::Uploading            => 'Enviando',
            self::AwaitingConfirmation => 'Confirmando',
            self::RetryScheduled       => 'Reintento programado',
            self::Successful           => 'Registrado',
            self::Failed               => 'Error',
            self::RequiresReview       => 'Requiere revisión',
            self::Cancelled            => 'Cancelado',
        };
    }
}
