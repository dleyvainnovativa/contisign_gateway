<?php

namespace App\Services\Documents;

use App\Models\Agent;
use App\Models\Client;
use App\Services\Pdf\PdfInspector;

/*
|--------------------------------------------------------------------------
| DocumentValidator — authoritative server-side validation
|--------------------------------------------------------------------------
| Agent-side checks only avoid wasted uploads; THESE are the ones that count.
| Per-client limits override the gateway defaults. Returns the first failure.
*/
class DocumentValidator
{
    public function __construct(private readonly PdfInspector $pdf) {}

    /**
     * @param array{original_filename:string,extension:string,mime:?string,size:int,absolute_path:string} $meta
     */
    public function validate(Client $client, Agent $agent, array $meta): ValidationResult
    {
        $settings = $client->settings;

        // --- Authorization ---
        if (! $client->enabled) {
            return ValidationResult::fail('CLIENT_DISABLED', 'El cliente está deshabilitado.');
        }
        if ($agent->client_id !== $client->id) {
            return ValidationResult::fail('AGENT_NOT_AUTHORIZED', 'El agente no pertenece a este cliente.');
        }
        if (! $agent->enabled) {
            return ValidationResult::fail('AGENT_DISABLED', 'El agente está deshabilitado.');
        }

        // --- Extension ---
        $allowed = $settings?->allowed_extensions
            ?? config('gateway.validation.allowed_extensions', ['pdf']);
        $ext = strtolower($meta['extension'] ?? '');
        if (! in_array($ext, array_map('strtolower', $allowed), true)) {
            return ValidationResult::fail('EXTENSION_NOT_ALLOWED', "Extensión no permitida (.$ext).");
        }

        // --- Size ---
        $maxMb = (int) ($settings?->max_file_mb ?? config('gateway.validation.max_file_mb', 15));
        if ($meta['size'] > $maxMb * 1024 * 1024) {
            return ValidationResult::fail('FILE_TOO_LARGE', "El archivo supera el máximo de {$maxMb} MB.");
        }
        $annexMaxKb = (int) config('contisign.annex.max_size_kb', 15360);
        if ($meta['size'] > $annexMaxKb * 1024) {
            return ValidationResult::fail('FILE_TOO_LARGE', 'El archivo supera el máximo aceptado por ContiSign (15 MB).');
        }

        // --- Actual file type (not just extension) ---
        if ($ext === 'pdf' && ! $this->pdf->looksLikePdf($meta['absolute_path'])) {
            return ValidationResult::fail('INVALID_FILE_TYPE', 'El archivo no es un PDF válido.');
        }

        // --- Page count (only enforced when determinable) ---
        $maxPages = (int) ($settings?->max_pages ?? config('gateway.validation.max_pages', 100));
        if ($ext === 'pdf' && $maxPages > 0) {
            $pages = $this->pdf->pageCount($meta['absolute_path']);
            if ($pages !== null && $pages > $maxPages) {
                return ValidationResult::fail('TOO_MANY_PAGES', "El documento excede {$maxPages} páginas ({$pages}).");
            }
        }

        return ValidationResult::pass();
    }
}
