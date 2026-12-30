<?php

use App\Services\Contisign\ContisignAuthService;
use App\Services\Contisign\RealContiSignClient;
use App\Services\Contisign\RegistrationRequest;
use Illuminate\Support\Facades\Http;

/*
| Executable spec for the live ContiSign (NOM-151) registration flow. When the
| real datatemplate body for a pre-made PDF is confirmed against a ContiSign
| sandbox, adjust RealContiSignClient and this test together — they are the
| single source of truth for the contract.
*/

beforeEach(function () {
    config()->set('contisign.registration_mode', 'nom151');

    Http::fake([
        '*/api/auth/signin'         => Http::response(['token' => 'tok', 'expiresIn' => 3600]),
        '*/api/uploaddocumentfile'  => Http::response(['ImageUrl' => 'https://cs/u.pdf', 'path' => 'files/u.pdf']),
        '*/api/createUniKey'        => Http::response(['UniKey' => 'OUABCD', 'contractId' => 'ct_1', 'personId' => 'pr_1']),
        '*/api/datatemplate'        => Http::response(['id' => 'CS-REAL-1']),
    ]);
});

function sampleRequest(): RegistrationRequest
{
    $file = tempnam(sys_get_temp_dir(), 'pdf');
    file_put_contents($file, "%PDF-1.4\n%%EOF");

    return new RegistrationRequest(
        documentUuid: 'uuid-1',
        absoluteFilePath: $file,
        originalFilename: 'EXP-1.pdf',
        fileSize: 12,
        mimeType: 'application/pdf',
        sha256: str_repeat('a', 64),
        pageCount: 1,
        contisignTemplateId: '1234',
    );
}

it('runs upload → unikey → datatemplate and returns the external id', function () {
    $client = new RealContiSignClient(app(ContisignAuthService::class));

    $result = $client->register(sampleRequest());

    expect($result->isSuccess())->toBeTrue()
        ->and($result->externalDocumentId)->toBe('CS-REAL-1');
});

it('sends datatemplate with OnlyNOM151 = true and no signers in nom151 mode', function () {
    (new RealContiSignClient(app(ContisignAuthService::class)))->register(sampleRequest());

    Http::assertSent(function ($request) {
        if (! str_contains($request->url(), 'datatemplate')) {
            return false;
        }
        return ($request['OnlyNOM151'] ?? null) === true
            && ($request['signatures'] ?? []) === [];
    });
});

it('authenticates before calling the API', function () {
    (new RealContiSignClient(app(ContisignAuthService::class)))->register(sampleRequest());
    Http::assertSent(fn ($request) => str_contains($request->url(), 'auth/signin'));
});
