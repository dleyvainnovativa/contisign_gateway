<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use Illuminate\View\View;

class AuditController extends Controller
{
    public function index(): View
    {
        $logs = AuditLog::with('user')->latest('created_at')->paginate(40);
        return view('admin.audit', compact('logs'));
    }
}
