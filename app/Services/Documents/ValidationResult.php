<?php

namespace App\Services\Documents;

/*
| Result of document validation. On failure, `reason` is an es-MX string shown
| in the panels; `code` is a stable machine code for filtering/metrics.
*/
final class ValidationResult
{
    public function __construct(
        public readonly bool $ok,
        public readonly ?string $code = null,
        public readonly ?string $reason = null,
    ) {}

    public static function pass(): self
    {
        return new self(true);
    }

    public static function fail(string $code, string $reason): self
    {
        return new self(false, $code, $reason);
    }
}
