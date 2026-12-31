<?php

/*
|--------------------------------------------------------------------------
| ContiSign integration configuration (Gateway)
|--------------------------------------------------------------------------
| Credentials and endpoints for the ContiSign e-signature / document API.
| Derived from the production Sistemas Contino integration, trimmed to what
| the Gateway needs. Per-client template assignment lives in the database
| (templates table), NOT here — this file only holds the global connection,
| auth, token lifecycle, HTTP, and annex constraints.
|
| ContiSign credentials are stored ONLY on the central server. Agents never
| see them and never talk to ContiSign directly.
*/

return [

    // Auth and API share the same base URL. dev = apidev.contisign.com.mx
    'base_url' => env('CONTISIGN_BASE_URL', 'https://api.contisign.com.mx'),

    'credentials' => [
        'email'    => env('CONTISIGN_EMAIL'),
        'password' => env('CONTISIGN_PASSWORD'),
    ],

    // The ContiSign user id sent in createUniKey / datatemplate payloads.
    'user_id' => env('CONTISIGN_ID'),

    /*
    | Which adapter the container resolves for App\Contracts\ContiSignClient.
    |   'mock' → MockContiSignClient (dev/test, no network, deterministic)
    |   'real' → RealContiSignClient (live ContiSign API)
    | Default to mock so nothing hits ContiSign until explicitly switched.
    */
    'driver' => env('CONTISIGN_DRIVER', 'mock'),

    /*
    | Registration flow a Gateway document must COMPLETE to count as
    | "registered in ContiSign". THIS IS THE ONE OPEN DECISION — confirm
    | against a live ContiSign test account before go-live. Supported:
    |
    |   'nom151'              → upload file → createUniKey → datatemplate with
    |                           OnlyNOM151=true (conservation/timestamp, no
    |                           signers). Best fit for bulk unattended PDFs.
    |   'template_signatures' → full flow incl. /api/signs (like Sistemas
    |                           Contino). Requires per-document signer data.
    |   'upload_only'         → upload file only; external id = returned path.
    |
    | The RealContiSignClient composes the sequence from this value, so
    | switching modes changes config only, not the rest of the system.
    */
    'registration_mode' => env('CONTISIGN_REGISTRATION_MODE', 'nom151'),

    'endpoints' => [
        'signin'        => '/api/auth/signin',
        'refresh'       => '/api/auth/refreshToken',
        'upload_file'   => '/api/uploaddocumentfile',
        'create_unikey' => '/api/createUniKey',
        'datatemplate'  => '/api/datatemplate',
        'send_signs'    => '/api/signs',
    ],

    'token' => [
        'cache_key'    => 'contisign.token',
        'fallback_ttl' => 3600,   // seconds, when API omits expiresIn
        'refresh_skew' => 120,    // refresh when within N seconds of expiry
    ],

    'http' => [
        'timeout'         => env('CONTISIGN_TIMEOUT', 60),
        'connect_timeout' => env('CONTISIGN_CONNECT_TIMEOUT', 15),
        'retries'         => env('CONTISIGN_RETRIES', 2),
    ],

    /*
    | Built-in ContiSign EMULATOR (dev/staging only — never production).
    | When enabled, the app serves a fake ContiSign API under
    | <APP_URL>/emulator/contisign that speaks the exact request/response
    | shapes RealContiSignClient expects (signin, uploaddocumentfile,
    | createUniKey, datatemplate, signs). This lets you run the full
    | CONTISIGN_DRIVER=real code path end-to-end without touching the live
    | ContiSign service. Point CONTISIGN_BASE_URL at the emulator:
    |
    |   CONTISIGN_DRIVER=real
    |   CONTISIGN_EMULATOR=true
    |   CONTISIGN_BASE_URL="${APP_URL}/emulator/contisign"
    |
    | Failure injection is driven by markers in the document name (see
    | docs/emulator.md): EMU_UPLOAD_FAIL, EMU_FAIL, EMU_RETRY, EMU_AMBIG.
    | The routes refuse to register when app()->isProduction().
    */
    'emulator' => [
        'enabled'    => env('CONTISIGN_EMULATOR', false),
        'latency_ms' => env('CONTISIGN_EMULATOR_LATENCY', 0),
    ],

    // ContiSign accepts image/PDF up to 15 MB per uploaded file.
    'annex' => [
        'max_size_kb' => env('CONTISIGN_ANNEX_MAX_KB', 15360),
        'mimes'       => ['pdf', 'jpg', 'jpeg', 'png'],
    ],
];
