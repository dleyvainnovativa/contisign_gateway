<?php

namespace App\Services\Contisign;

/*
|--------------------------------------------------------------------------
| RegistrationOutcome — how a ContiSign registration attempt resolved
|--------------------------------------------------------------------------
| Drives the worker's next move:
|   Success   → mark document successful, store external id.
|   Retryable → schedule a backoff retry (transient: timeout, 429, 5xx).
|   Permanent → mark failed (4xx that won't change: bad template, bad file).
|   Ambiguous → we sent it but can't confirm the result → requires_review,
|               NEVER a blind retry (could double-register).
*/
enum RegistrationOutcome: string
{
    case Success   = 'success';
    case Retryable = 'retryable';
    case Permanent = 'permanent';
    case Ambiguous = 'ambiguous';
}
