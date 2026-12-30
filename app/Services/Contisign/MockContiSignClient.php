<?php

namespace App\Services\Contisign;

use App\Contracts\ContiSignClient;
use Illuminate\Support\Str;

/*
|--------------------------------------------------------------------------
| MockContiSignClient — deterministic, no network
|--------------------------------------------------------------------------
| The default driver. Lets the entire pipeline (reception → queue → retry →
| reconciliation → state machine → panels) be built and tested before the
| live API is confirmed. Behavior is steered by markers in the filename so
| tests can exercise every branch:
|
|   name contains "FAIL"   → Permanent failure
|   name contains "RETRY"  → Retryable failure
|   name contains "AMBIG"  → Ambiguous outcome (→ requires_review)
|   otherwise              → Success with a deterministic external id
*/
class MockContiSignClient implements ContiSignClient
{
    public function register(RegistrationRequest $request): RegistrationResult
    {
        $name = Str::upper($request->originalFilename);

        if (str_contains($name, 'FAIL')) {
            return RegistrationResult::failure(
                RegistrationOutcome::Permanent,
                step: 'datatemplate',
                httpStatus: 422,
                errorCode: 'MOCK_PERMANENT',
                errorMessage: 'Mock permanent failure (filename contains FAIL).',
            );
        }

        if (str_contains($name, 'RETRY')) {
            return RegistrationResult::failure(
                RegistrationOutcome::Retryable,
                step: 'upload_file',
                httpStatus: 503,
                errorCode: 'MOCK_RETRYABLE',
                errorMessage: 'Mock transient failure (filename contains RETRY).',
            );
        }

        if (str_contains($name, 'AMBIG')) {
            return RegistrationResult::failure(
                RegistrationOutcome::Ambiguous,
                step: 'datatemplate',
                httpStatus: null,
                errorCode: 'MOCK_AMBIGUOUS',
                errorMessage: 'Mock ambiguous outcome (filename contains AMBIG).',
            );
        }

        $suffix = substr($request->sha256 ?? md5($request->documentUuid), 0, 8);

        return RegistrationResult::success(
            externalDocumentId: 'CS-MOCK-' . Str::upper($suffix),
            unikey: 'OUMOCK' . Str::upper(Str::random(4)),
            contractId: 'ct_' . $suffix,
            personId: 'pr_' . $suffix,
            raw: ['mock' => true],
        );
    }

    public function reconcile(RegistrationRequest $request, ?string $externalReference = null): RegistrationResult
    {
        // The mock "finds" the deterministic id it would have produced.
        $suffix = substr($request->sha256 ?? md5($request->documentUuid), 0, 8);
        return RegistrationResult::success(externalDocumentId: 'CS-MOCK-' . Str::upper($suffix));
    }

    public function healthCheck(): bool
    {
        return true;
    }
}
