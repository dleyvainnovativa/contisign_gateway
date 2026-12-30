<?php

namespace App\Services\Contisign;

/*
|--------------------------------------------------------------------------
| RegistrationResult — the outcome of a ContiSign registration attempt
|--------------------------------------------------------------------------
| Returned by every ContiSignClient::register() call. The worker reads
| ->outcome to decide the document's next state and persists the external
| identifiers + a document_attempts row from the rest.
*/
final class RegistrationResult
{
    public function __construct(
        public readonly RegistrationOutcome $outcome,
        public readonly ?string $externalDocumentId = null,
        public readonly ?string $externalUnikey = null,
        public readonly ?string $externalContractId = null,
        public readonly ?string $externalPersonId = null,
        public readonly ?int $httpStatus = null,
        public readonly ?string $errorCode = null,
        public readonly ?string $errorMessage = null,
        // The step that produced the outcome (upload_file|create_unikey|
        // datatemplate|signs), useful for attempt logging and reconciliation.
        public readonly ?string $step = null,
        public readonly array $raw = [],
    ) {}

    public function isSuccess(): bool
    {
        return $this->outcome === RegistrationOutcome::Success;
    }

    public static function success(
        string $externalDocumentId,
        ?string $unikey = null,
        ?string $contractId = null,
        ?string $personId = null,
        array $raw = [],
    ): self {
        return new self(
            outcome: RegistrationOutcome::Success,
            externalDocumentId: $externalDocumentId,
            externalUnikey: $unikey,
            externalContractId: $contractId,
            externalPersonId: $personId,
            raw: $raw,
        );
    }

    public static function failure(
        RegistrationOutcome $outcome,
        ?string $step = null,
        ?int $httpStatus = null,
        ?string $errorCode = null,
        ?string $errorMessage = null,
        array $raw = [],
    ): self {
        return new self(
            outcome: $outcome,
            httpStatus: $httpStatus,
            errorCode: $errorCode,
            errorMessage: $errorMessage,
            step: $step,
            raw: $raw,
        );
    }
}
