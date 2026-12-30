<?php

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Models\Document;
use App\Services\Stats\StatsService;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __construct(private readonly StatsService $stats) {}

    public function index(Request $request): View
    {
        $client = $request->user()->client;

        return view('portal.dashboard', [
            'client' => $client,
            'm'      => $this->stats->metrics($client),
            'series' => $this->stats->hourlySeries($client),
            'agents' => $this->stats->agents($client),
            'recent' => Document::where('client_id', $client->id)->with('agent')->latest('id')->limit(6)->get(),
        ]);
    }
}
