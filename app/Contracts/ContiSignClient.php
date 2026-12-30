<?php

namespace App\Contracts;

use App\Services\Contisign\RegistrationRequest;
use App\Services\Contisign\RegistrationResult;

/*
|--------------------------------------------------------------------------
| ContiSignClient — the one seam between the Gateway and ContiSign
|--------------------------------------------------------------------------
| The whole system depends on THIS interface, never on a concrete class.
| The container resolves MockContiSignClient (dev/test) or
| RealContiSignClient (live) based on config('contisign.driver').
|
| This isolates the one open question (which registration flow a document
| must complete) behind the adapter: the queue, retry, reconciliation and
| state-machine code never change when the flow is confirmed.
*/
interface ContiSignClient
{
    /**
     * Register a single document in ContiSign. MUST NOT throw for expected
     * API failures — classify them into a RegistrationResult instead, so the
     * worker can decide retry vs. fail vs. review.
     */
    public function register(RegistrationRequest $request): RegistrationResult;

    /**
     * Attempt to reconcile an ambiguous outcome (we sent it but never got a
     * clean confirmation). If ContiSign offers no lookup, implementations
     * return an Ambiguous result so the document stays in requires_review.
     */
    public function reconcile(RegistrationRequest $request, ?string $externalReference = null): RegistrationResult;

    /** Lightweight connectivity/auth check for the dashboard "ContiSign status". */
    public function healthCheck(): bool;
}
