<?php

namespace App\Services\Pdf;

use Illuminate\Support\Facades\Log;
use Symfony\Component\Process\Process;

/*
|--------------------------------------------------------------------------
| PdfInspector — PDF page counting / basic validation via Poppler
|--------------------------------------------------------------------------
| Uses `pdfinfo` (poppler-utils). Returns null when the tool is unavailable or
| the file can't be parsed, so callers decide how strict to be (validation
| treats "unknown page count" as a soft pass unless a max is enforced).
*/
class PdfInspector
{
    /** Return the page count, or null if it can't be determined. */
    public function pageCount(string $absolutePath): ?int
    {
        if (! is_file($absolutePath)) {
            return null;
        }

        try {
            $process = new Process(['pdfinfo', $absolutePath]);
            $process->setTimeout(30);
            $process->run();

            if (! $process->isSuccessful()) {
                Log::warning('pdfinfo failed.', ['path' => basename($absolutePath), 'err' => $process->getErrorOutput()]);
                return null;
            }

            if (preg_match('/^Pages:\s+(\d+)/m', $process->getOutput(), $m)) {
                return (int) $m[1];
            }
        } catch (\Throwable $e) {
            Log::warning('pdfinfo not available or threw.', ['error' => $e->getMessage()]);
        }

        return null;
    }

    /** True if the file's magic bytes look like a PDF. */
    public function looksLikePdf(string $absolutePath): bool
    {
        $fh = @fopen($absolutePath, 'rb');
        if ($fh === false) {
            return false;
        }
        $head = fread($fh, 5);
        fclose($fh);
        return $head === '%PDF-';
    }
}
