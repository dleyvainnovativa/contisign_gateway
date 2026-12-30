<?php

namespace App\Http\Controllers\Portal;

use App\Enums\DocumentStatus;
use App\Http\Controllers\Controller;
use App\Models\Document;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DocumentController extends Controller
{
    public function index(Request $request): View
    {
        $clientId = $request->user()->client_id;

        $documents = Document::query()
            ->where('client_id', $clientId)   // strict client isolation
            ->with('agent')
            ->when($request->filled('q'), function ($query) use ($request) {
                $q = trim($request->string('q'));
                $query->where(fn ($w) => $w->where('original_filename', 'like', "%{$q}%")
                    ->orWhere('external_document_id', 'like', "%{$q}%"));
            })
            ->when($request->filled('status'), fn ($query) => $query->where('status', $request->string('status')))
            ->latest('id')
            ->paginate(25)
            ->withQueryString();

        return view('portal.documents.index', [
            'documents' => $documents,
            'statuses'  => DocumentStatus::cases(),
        ]);
    }

    public function show(Request $request, Document $document): View
    {
        // Isolation: a client may only open its own documents.
        abort_unless($document->client_id === $request->user()->client_id, 404);

        $document->load(['agent', 'events' => fn ($q) => $q->latest('created_at')]);
        return view('portal.documents.show', compact('document'));
    }
}
