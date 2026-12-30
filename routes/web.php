<?php

use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Admin;
use App\Http\Controllers\Portal;
use App\Http\Middleware\EnsureClientUser;
use App\Http\Middleware\EnsureStaff;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Web routes — administration panel + client portal (es-MX)
|--------------------------------------------------------------------------
*/

Route::get('/', function () {
    if (! Auth::check()) {
        return redirect()->route('login');
    }
    return redirect()->route(Auth::user()->isStaff() ? 'admin.dashboard' : 'portal.dashboard');
});

// Auth
Route::middleware('guest')->group(function () {
    Route::get('login', [LoginController::class, 'show'])->name('login');
    Route::post('login', [LoginController::class, 'login'])->name('login.attempt');
});
Route::post('logout', [LoginController::class, 'logout'])->middleware('auth')->name('logout');

// ───── Administration panel ─────
Route::middleware(['auth', EnsureStaff::class])->prefix('admin')->name('admin.')->group(function () {
    Route::get('/', [Admin\DashboardController::class, 'index'])->name('dashboard');

    Route::get('documents', [Admin\DocumentController::class, 'index'])->name('documents.index');
    Route::get('documents/{document}', [Admin\DocumentController::class, 'show'])->name('documents.show');
    Route::post('documents/{document}/retry', [Admin\DocumentController::class, 'retry'])->name('documents.retry');
    Route::post('documents/{document}/cancel', [Admin\DocumentController::class, 'cancel'])->name('documents.cancel');

    Route::get('clients', [Admin\ClientController::class, 'index'])->name('clients.index');
    Route::post('clients/{client}/pause', [Admin\ClientController::class, 'pause'])->name('clients.pause');
    Route::post('clients/{client}/resume', [Admin\ClientController::class, 'resume'])->name('clients.resume');
    Route::post('clients/{client}/enroll', [Admin\ClientController::class, 'enroll'])->name('clients.enroll');

    Route::get('agents', [Admin\AgentController::class, 'index'])->name('agents.index');
    Route::post('agents/{agent}/toggle', [Admin\AgentController::class, 'toggle'])->name('agents.toggle');
    Route::post('agents/{agent}/revoke', [Admin\AgentController::class, 'revoke'])->name('agents.revoke');

    Route::get('control', [Admin\ProcessControlController::class, 'index'])->name('control.index');
    Route::post('control/{action}', [Admin\ProcessControlController::class, 'act'])->name('control.action');

    Route::get('audit', [Admin\AuditController::class, 'index'])->name('audit.index');
});

// ───── Client portal ─────
Route::middleware(['auth', EnsureClientUser::class])->prefix('portal')->name('portal.')->group(function () {
    Route::get('/', [Portal\DashboardController::class, 'index'])->name('dashboard');
    Route::get('documents', [Portal\DocumentController::class, 'index'])->name('documents.index');
    Route::get('documents/{document}', [Portal\DocumentController::class, 'show'])->name('documents.show');
});
