<?php

use App\Http\Controllers\Dev\ContiSignEmulatorController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| ContiSign Emulator routes  (DEV / STAGING ONLY)
|--------------------------------------------------------------------------
| Loaded by ContiSignServiceProvider under the prefix "emulator/contisign"
| ONLY when config('contisign.emulator.enabled') is true and the app is not
| in production. Stateless (api middleware, no CSRF) so RealContiSignClient
| can POST to them exactly as it would to the live API.
|
| Final paths (point CONTISIGN_BASE_URL at <APP_URL>/emulator/contisign):
|   POST /emulator/contisign/api/auth/signin
|   POST /emulator/contisign/api/auth/refreshToken
|   POST /emulator/contisign/api/uploaddocumentfile
|   POST /emulator/contisign/api/createUniKey
|   POST /emulator/contisign/api/datatemplate
|   POST /emulator/contisign/api/signs
*/

Route::post('/api/auth/signin', [ContiSignEmulatorController::class, 'signin']);
Route::post('/api/auth/refreshToken', [ContiSignEmulatorController::class, 'refresh']);
Route::post('/api/uploaddocumentfile', [ContiSignEmulatorController::class, 'uploadFile']);
Route::post('/api/createUniKey', [ContiSignEmulatorController::class, 'createUniKey']);
Route::post('/api/datatemplate', [ContiSignEmulatorController::class, 'dataTemplate']);
Route::post('/api/signs', [ContiSignEmulatorController::class, 'signs']);
