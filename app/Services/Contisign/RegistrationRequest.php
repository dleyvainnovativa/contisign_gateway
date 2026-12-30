<?php

namespace App\Services\Contisign;

/*
|--------------------------------------------------------------------------
| RegistrationRequest — everything the ContiSign client needs for one doc
|--------------------------------------------------------------------------
| Built by the worker from the Document + its client's assigned template.
| Deliberately framework-free so the adapter is easy to unit-test.
*/
final class RegistrationRequest
{
    public function __construct(
        public readonly string $documentUuid,
        public readonly string $absoluteFilePath,
        public readonly string $originalFilename,
        public readonly int $fileSize,
        public readonly ?string $mimeType = null,
        public readonly ?string $sha256 = null,
        public readonly ?int $pageCount = null,
        // ContiSign-side template id (from the client's assigned template).
        public readonly ?string $contisignTemplateId = null,
        // Optional signer data for template_signatures mode.
        public readonly array $signers = [],
        // Free-form metadata forwarded to the adapter (document name, etc.).
        public readonly array $meta = [],
    ) {}
}
