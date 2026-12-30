<?php

namespace App\Http\Controllers\Admin;

use App\Enums\DocumentStatus;
use App\Http\Controllers\Controller;
use App\Models\Client;
use App\Services\Agents\EnrollmentService;
use App\Services\Audit\AuditLogger;
use App\Services\Processing\EmergencyControls;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ClientController extends Controller
{
    public function __construct(
        private readonly EmergencyControls $controls,
        private readonly EnrollmentService $enrollment,
        private readonly AuditLogger $audit,
    ) {}

    public function index(): View
    {
        $clients = Client::with(['settings.assignedTemplate'])
            ->withCount([
                'documents',
                'documents as registered_count' => fn ($q) => $q->where('status', DocumentStatus::Successful->value),
                'documents as pending_count' => fn ($q) => $q->whereIn('status', [
                    DocumentStatus::Queued->value, DocumentStatus::Uploading->value,
                    DocumentStatus::AwaitingConfirmation->value, DocumentStatus::RetryScheduled->value,
                ]),
                'agents',
            ])
            ->orderBy('name')
            ->get();

        return view('admin.clients.index', compact('clients'));
    }

    public function pause(Request $request, Client $client): RedirectResponse
    {
        $this->controls->pauseClient($client, $request->user());
        return back()->with('status', "Procesamiento pausado para {$client->name}.");
    }

    public function resume(Request $request, Client $client): RedirectResponse
    {
        $this->controls->resumeClient($client, $request->user());
        return back()->with('status', "Procesamiento reanudado para {$client->name}.");
    }

    public function enroll(Request $request, Client $client): RedirectResponse
    {
        $result = $this->enrollment->createCode($client, $request->user());
        $this->audit->log('agent.enroll_code', $client, user: $request->user());

        return back()->with('status',
            "Código de inscripción para {$client->name}: {$result['code']} (válido hasta {$result['enrollment']->expires_at->format('H:i')}).");
    }
}
