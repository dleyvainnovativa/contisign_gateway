<?php

namespace App\Http\Controllers\Admin;

use App\Enums\AgentStatus;
use App\Http\Controllers\Controller;
use App\Models\Agent;
use App\Services\Agents\EnrollmentService;
use App\Services\Audit\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class AgentController extends Controller
{
    public function __construct(
        private readonly EnrollmentService $enrollment,
        private readonly AuditLogger $audit,
    ) {}

    public function index(): View
    {
        $agents = Agent::with(['client', 'settings'])
            ->orderByDesc('last_heartbeat_at')
            ->paginate(25);

        return view('admin.agents.index', compact('agents'));
    }

    public function toggle(Request $request, Agent $agent): RedirectResponse
    {
        $enable = ! $agent->enabled;
        $agent->update([
            'enabled' => $enable,
            'status'  => $enable ? AgentStatus::Provisioning->value : AgentStatus::Disabled->value,
        ]);
        $this->audit->log($enable ? 'agent.enable' : 'agent.disable', $agent, user: $request->user());

        return back()->with('status', $enable ? "Agente {$agent->name} habilitado." : "Agente {$agent->name} deshabilitado.");
    }

    public function revoke(Request $request, Agent $agent): RedirectResponse
    {
        $this->enrollment->revoke($agent);
        $this->audit->log('agent.revoke', $agent, user: $request->user());

        return back()->with('status', "Credenciales revocadas para {$agent->name}.");
    }
}
