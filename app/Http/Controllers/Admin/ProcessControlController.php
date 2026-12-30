<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\Processing\EmergencyControls;
use App\Services\Settings\SettingsService;
use App\Services\Stats\StatsService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ProcessControlController extends Controller
{
    public function __construct(
        private readonly EmergencyControls $controls,
        private readonly SettingsService $settings,
        private readonly StatsService $stats,
    ) {}

    public function index(): View
    {
        return view('admin.control', [
            'processing'    => (bool) $this->settings->get('processing_enabled', true),
            'reception'     => (bool) $this->settings->get('reception_enabled', true),
            'emergencyStop' => $this->settings->emergencyStop(),
            'm'             => $this->stats->metrics(),
        ]);
    }

    public function act(Request $request, string $action): RedirectResponse
    {
        $user = $request->user();

        match ($action) {
            'global-pause'     => $this->controls->pauseGlobalProcessing($user),
            'global-resume'    => $this->controls->resumeGlobalProcessing($user),
            'reception-pause'  => $this->controls->pauseReception($user),
            'reception-resume' => $this->controls->resumeReception($user),
            'emergency-stop'   => $this->controls->emergencyStop($user),
            'emergency-clear'  => $this->controls->clearEmergencyStop($user),
            default            => abort(404),
        };

        return back()->with('status', 'Control de procesos actualizado.');
    }
}
