<?php

namespace App\Services\Documents;

use App\Enums\DocumentStatus;
use App\Models\Agent;
use App\Models\Document;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

/*
|--------------------------------------------------------------------------
| ReceptionService — idempotent document intake (received → queued)
|--------------------------------------------------------------------------
| The HTTP reception path. Safe-stores the file + metadata, validates, and
| hands the document to the queue by moving it to `queued`. Returns promptly;
| NO ContiSign work happens here (that's the Phase 3 worker).
|
| Idempotency: a repeat submission of the same client-generated uuid returns
| the EXISTING document instead of creating a duplicate — the key guard
| against double-registration.
*/
class ReceptionService
{
    public function __construct(
        private readonly DocumentStorageService $storage,
        private readonly DocumentValidator $validator,
        private readonly DocumentStateMachine $stateMachine,
        private readonly \App\Services\Pdf\PdfInspector $pdf,
    ) {}

    /**
     * @return array{document: Document, duplicate: bool}
     */
    public function receive(Agent $agent, array $data, UploadedFile $file): array
    {
        $uuid = $data['uuid'];

        // --- Idempotency: return the existing record verbatim. ---
        $existing = Document::where('uuid', $uuid)->first();
        if ($existing) {
            return ['document' => $existing, 'duplicate' => true];
        }

        $client = $agent->client;
        $ext = strtolower($data['extension'] ?? $file->getClientOriginalExtension() ?: 'pdf');

        // --- Store the file first (so hashing/inspection read the final copy). ---
        $relativePath = $this->storage->store($file, $client, $uuid, $ext);
        $absolute = $this->storage->absolutePath($relativePath);
        $sha = $data['sha256'] ?? $this->storage->hash($absolute);
        $pageCount = $ext === 'pdf' ? $this->pdf->pageCount($absolute) : null;

        // --- Create the document (received). ---
        $document = new Document([
            'uuid'                   => $uuid,
            'client_id'              => $client->id,
            'agent_id'               => $agent->id,
            'template_id'            => $client->settings?->assigned_template_id,
            'original_filename'      => $data['original_filename'] ?? $file->getClientOriginalName(),
            'original_relative_path' => $data['relative_path'] ?? null,
            'storage_path'           => $relativePath,
            'mime_type'              => $file->getClientMimeType(),
            'file_size'              => $file->getSize(),
            'sha256'                 => $sha,
            'page_count'             => $pageCount,
            'status'                 => DocumentStatus::Received->value,
            'received_at'            => now(),
        ]);
        $document->save();
        $this->logInitialEvent($document);

        // --- Validate (received → validating → queued | failed). ---
        $this->stateMachine->transition($document, DocumentStatus::Validating, 'Validación en curso', actor: 'server:reception');

        // Integrity: the agent-provided hash must match what we stored.
        if (! empty($data['sha256']) && ! hash_equals($data['sha256'], $this->storage->hash($absolute))) {
            return $this->reject($document, 'INTEGRITY_MISMATCH', 'El hash del archivo no coincide con el recibido.');
        }

        // Configurable duplicate-content policy (default: allow identical PDFs).
        if ($client->settings?->reject_duplicate_content) {
            $dup = Document::where('client_id', $client->id)
                ->where('sha256', $sha)
                ->where('uuid', '!=', $uuid)
                ->exists();
            if ($dup) {
                return $this->reject($document, 'DUPLICATE_CONTENT', 'Contenido duplicado (política del cliente).');
            }
        }

        $result = $this->validator->validate($client, $agent, [
            'original_filename' => $document->original_filename,
            'extension'         => $ext,
            'mime'              => $document->mime_type,
            'size'              => (int) $document->file_size,
            'absolute_path'     => $absolute,
        ]);

        if (! $result->ok) {
            return $this->reject($document, $result->code ?? 'VALIDATION_FAILED', $result->reason ?? 'Documento rechazado.');
        }

        $this->stateMachine->transition($document, DocumentStatus::Queued, 'Validado, en cola', actor: 'server:reception');

        return ['document' => $document->fresh(), 'duplicate' => false];
    }

    private function reject(Document $document, string $code, string $reason): array
    {
        $this->stateMachine->transition(
            $document,
            DocumentStatus::Failed,
            $reason,
            context: ['code' => $code],
            actor: 'server:reception',
            attributes: ['rejected_reason' => $reason, 'last_error_code' => $code],
        );

        return ['document' => $document->fresh(), 'duplicate' => false];
    }

    private function logInitialEvent(Document $document): void
    {
        DB::table('document_events')->insert([
            'document_id' => $document->id,
            'from_status' => null,
            'to_status'   => DocumentStatus::Received->value,
            'reason'      => 'Recibido por el servidor',
            'actor'       => 'server:reception',
            'created_at'  => now(),
        ]);
    }
}
