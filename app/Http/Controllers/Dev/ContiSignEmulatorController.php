<?php

namespace App\Http\Controllers\Dev;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/*
|--------------------------------------------------------------------------
| ContiSignEmulatorController  (DEV / STAGING ONLY)
|--------------------------------------------------------------------------
| A faithful fake of the ContiSign API. It mirrors the exact request and
| response shapes that App\Services\Contisign\RealContiSignClient and
| ContisignAuthService depend on, so you can exercise the full
| CONTISIGN_DRIVER=real pipeline — auth caching, 401 re-auth, upload,
| createUniKey, datatemplate, signs, and the ambiguous/retryable/permanent
| classification — WITHOUT calling the live ContiSign service.
|
| Routes are registered by ContiSignServiceProvider only when
| config('contisign.emulator.enabled') is true AND the app is not in
| production. See docs/emulator.md.
|
| FAILURE INJECTION — put a marker anywhere in the document name:
|   EMU_UPLOAD_FAIL → uploaddocumentfile returns HTTP 500  (retryable, pre-send)
|   EMU_RETRY       → datatemplate returns HTTP 503        (retryable)
|   EMU_FAIL        → datatemplate returns HTTP 422        (permanent)
|   EMU_AMBIG       → datatemplate returns HTTP 200 with NO id (ambiguous)
|   (no marker)     → full success, external id "EMU-DOC-XXXXXXXX"
*/
class ContiSignEmulatorController
{
    /** POST /api/auth/signin — { email, password } → { token, expiresIn } */
    public function signin(Request $request): JsonResponse
    {
        $this->latency();

        if (! $request->filled('email') || ! $request->filled('password')) {
            return response()->json(['message' => 'email and password are required'], 422);
        }

        return $this->tokenResponse();
    }

    /** POST /api/auth/refreshToken — Authorization header → { token, expiresIn } */
    public function refresh(Request $request): JsonResponse
    {
        $this->latency();

        if (! $this->hasBearer($request)) {
            return response()->json(['message' => 'missing token'], 401);
        }

        return $this->tokenResponse();
    }

    /** POST /api/uploaddocumentfile — multipart (file, type=annexed) → { ImageUrl, path } */
    public function uploadFile(Request $request): JsonResponse
    {
        if ($guard = $this->requireAuth($request)) {
            return $guard;
        }
        $this->latency();

        $name = $request->file('file')?->getClientOriginalName() ?? 'document.pdf';

        if (str_contains($name, 'EMU_UPLOAD_FAIL')) {
            return response()->json(['message' => 'emulated upload failure'], 500);
        }

        $id = (string) Str::uuid();

        return response()->json([
            'ImageUrl' => "https://emulator.local/contisign/img/{$id}",
            'path'     => 'emu/uploads/' . $id . '-' . Str::slug(pathinfo($name, PATHINFO_FILENAME)) . '.pdf',
        ]);
    }

    /** POST /api/createUniKey — json → { UniKey, contractId, personId } */
    public function createUniKey(Request $request): JsonResponse
    {
        if ($guard = $this->requireAuth($request)) {
            return $guard;
        }
        $this->latency();

        return response()->json([
            'UniKey'     => $request->input('UniKey') ?: ('OU' . strtoupper(Str::random(8))),
            'contractId' => random_int(100000, 999999),
            'personId'   => random_int(100000, 999999),
        ]);
    }

    /** POST /api/datatemplate — json → { id }  (the external document id) */
    public function dataTemplate(Request $request): JsonResponse
    {
        if ($guard = $this->requireAuth($request)) {
            return $guard;
        }
        $this->latency();

        $name = (string) ($request->input('DocumentName') ?? '');

        if (str_contains($name, 'EMU_FAIL')) {
            return response()->json(['message' => 'emulated permanent rejection', 'code' => 'EMU_FAIL'], 422);
        }
        if (str_contains($name, 'EMU_RETRY')) {
            return response()->json(['message' => 'emulated transient error'], 503);
        }
        if (str_contains($name, 'EMU_AMBIG')) {
            // 2xx but no id → RealContiSignClient classifies this as Ambiguous.
            return response()->json(['status' => 'accepted', 'note' => 'emulated ambiguous (no id returned)']);
        }

        return response()->json([
            'id'          => 'EMU-DOC-' . strtoupper(Str::random(8)),
            'DocumentName' => $name,
            'OnlyNOM151'  => (bool) $request->input('OnlyNOM151', false),
        ]);
    }

    /** POST /api/signs — json → { ok } */
    public function signs(Request $request): JsonResponse
    {
        if ($guard = $this->requireAuth($request)) {
            return $guard;
        }
        $this->latency();

        return response()->json([
            'ok'     => true,
            'firmas' => (int) $request->input('firmas', 0),
        ]);
    }

    /* ---------------- helpers ---------------- */

    private function tokenResponse(): JsonResponse
    {
        return response()->json([
            'token'     => 'emu_' . Str::random(40),
            // ISO-8601 string → ContisignAuthService::resolveExpiry() parses it.
            'expiresIn' => now()->addHour()->toIso8601String(),
        ]);
    }

    private function requireAuth(Request $request): ?JsonResponse
    {
        if (! $this->hasBearer($request)) {
            // Exercises RealContiSignClient::retryOn401 one-shot re-auth.
            return response()->json(['message' => 'unauthorized'], 401);
        }

        return null;
    }

    private function hasBearer(Request $request): bool
    {
        return trim((string) $request->header('Authorization')) !== '';
    }

    private function latency(): void
    {
        $ms = (int) config('contisign.emulator.latency_ms', 0);
        if ($ms > 0) {
            usleep($ms * 1000);
        }
    }
}
