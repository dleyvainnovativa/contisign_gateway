<?php

namespace App\Http\Controllers\Admin;

use App\Enums\DocumentStatus;
use App\Http\Controllers\Controller;
use App\Models\Client;
use App\Models\Document;
use App\Services\Audit\AuditLogger;
use App\Services\Documents\DocumentStateMachine;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DocumentController extends Controller
{
    public function __construct(
        private readonly DocumentStateMachine $stateMachine,
        private readonly AuditLogger $audit,
    ) {}

    public function index(Request $request): View
    {
        $documents = Document::query()
            ->with(['client', 'agent'])
            ->when($request->filled('q'), function ($query) use ($request) {
                $q = trim($request->string('q'));
                $query->where(function ($w) use ($q) {
                    $w->where('original_filename', 'like', "%{$q}%")
                      ->orWhere('uuid', 'like', "%{$q}%")
                      ->orWhere('external_document_id', 'like', "%{$q}%");
                });
            })
            ->when($request->filled('status'), fn ($query) => $query->where('status', $request->string('status')))
            ->when($request->filled('client_id'), fn ($query) => $query->where('client_id', $request->integer('client_id')))
            ->when($request->filled('date'), fn ($query) => $query->whereDate('created_at', $request->date('date')))
            ->latest('id')
            ->paginate(25)
            ->withQueryString();

        return view('admin.documents.index', [
            'documents' => $documents,
            'clients'   => Client::orderBy('name')->get(['id', 'name']),
            'statuses'  => DocumentStatus::cases(),
        ]);
    }

    public function show(Document $document): View
    {
        $document->load(['client', 'agent', 'template', 'attempts', 'events' => fn ($q) => $q->latest('created_at')]);
        return view('admin.documents.show', compact('document'));
    }

    public function retry(Request $request, Document $document): RedirectResponse
    {
        if (! in_array($document->status, [DocumentStatus::Failed, DocumentStatus::RequiresReview], true)) {
            return back()->withErrors('Solo se pueden reintentar documentos con error o en revisión.');
        }

        $this->stateMachine->transition($document, DocumentStatus::Queued, 'Reintento manual', actor: 'user:' . $request->user()->id, attributes: [
            'next_retry_at'   => null,
            'last_error_code' => null,
        ]);
        $this->audit->log('document.retry', $document, user: $request->user());

        return back()->with('status', "Documento {$document->uuid} reencolado.");
    }

    public function cancel(Request $request, Document $document): RedirectResponse
    {
        if (! $document->status->canTransitionTo(DocumentStatus::Cancelled)) {
            return back()->withErrors('Este documento no se puede cancelar en su estado actual.');
        }

        $this->stateMachine->transition($document, DocumentStatus::Cancelled, 'Cancelado por el administrador', actor: 'user:' . $request->user()->id);
        $this->audit->log('document.cancel', $document, user: $request->user());

        return back()->with('status', "Documento {$document->uuid} cancelado.");
    }
}
