<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Document;
use App\Services\Settings\SettingsService;
use App\Services\Stats\StatsService;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __construct(
        private readonly StatsService $stats,
        private readonly SettingsService $settings,
    ) {}

    public function index(): View
    {
        return view('admin.dashboard', [
            'm'          => $this->stats->metrics(),
            'series'     => $this->stats->hourlySeries(),
            'agents'     => $this->stats->agents(),
            'recent'     => Document::with(['client', 'agent'])->latest('id')->limit(6)->get(),
            'contisign'  => $this->stats->contiSignHealthy(),
            'processing' => $this->settings->processingEnabled(),
            'reception'  => $this->settings->receptionEnabled(),
        ]);
    }
}
