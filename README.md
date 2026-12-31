# ContiSign Gateway — Phase 1 Foundation

On-premises system that auto-registers large volumes of PDFs into **ContiSign**
via its API. A Laravel central server owns all state, credentials and
scheduling; lightweight C# Windows agents watch local folders and push files.
This package is **Phase 1 (Foundation)** from the build roadmap: the data model,
configuration, state enums, and the ContiSign integration seam.

> UI strings are Mexican Spanish (es-MX); code, tables and docs are English.

## What's in this package

```
config/contisign.php          ContiSign connection, auth, HTTP, registration mode
config/gateway.php            Operational defaults (limits, retention, storage, retry)
.env.example                  Gateway + ContiSign environment variables
database/migrations/          13 migrations — the full schema (§15 of the spec)
app/Enums/                    DocumentStatus, LocalTrackingStatus, AgentStatus, UserRole
app/Models/                   Eloquent models for every table + User (role, client_id)
app/Contracts/ContiSignClient.php        the one seam to ContiSign
app/Services/Contisign/       Auth service (reused), Mock + Real clients, DTOs
app/Providers/ContiSignServiceProvider.php   binds the contract by driver
```

## Install into a Laravel project

This drops onto a fresh **Laravel 11/12+ (PHP 8.3+)** app (target: Laravel 13 /
PHP 8.5). Sanctum is used for agent auth.

```bash
composer create-project laravel/laravel contisign-gateway
cd contisign-gateway
composer require laravel/sanctum

# copy this package's app/, config/, database/, .env.example over the base app
# then:
php artisan install:api            # publishes Sanctum
php artisan queue:table            # jobs table (database queue)
php artisan cache:table            # cache + cache_locks (atomic concurrency locks)
```

**Queue stack: database + cron (no Redis).** Run the worker from cron on a
short interval, e.g. every minute:

```cron
* * * * * cd /path/to/app && php artisan queue:work --stop-when-empty --max-time=55 >> /dev/null 2>&1
```

and the scheduler:

```cron
* * * * * cd /path/to/app && php artisan schedule:run >> /dev/null 2>&1
```

Register the service provider in `bootstrap/providers.php`:

```php
return [
    App\Providers\AppServiceProvider::class,
    App\Providers\ContiSignServiceProvider::class,
];
```

Add the `documents` disk in `config/filesystems.php`:

```php
'documents' => [
    'driver' => 'local',
    'root'   => storage_path('app/documents'),
    'visibility' => 'private',
    'throw'  => true,
],
```

Then:

```bash
cp .env.example .env   # merge with your base .env; set APP_KEY, DB_*, Redis
php artisan migrate
```

## The ContiSign seam (how it stays flexible)

Everything depends on `App\Contracts\ContiSignClient`, never a concrete class.
The container resolves it from `config('contisign.driver')`:

- **`mock`** (default) — `MockContiSignClient`, no network, deterministic.
  Steer its behaviour with filename markers while building the pipeline:
  `FAIL` → permanent, `RETRY` → retryable, `AMBIG` → requires-review, else
  success with a stable `CS-MOCK-…` id.
- **`real`** — `RealContiSignClient`, the live four-step flow
  (uploaddocumentfile → createUniKey → datatemplate → signs), reusing your
  `ContisignAuthService` token lifecycle verbatim.

To exercise the **`real`** path end-to-end without the live ContiSign service,
enable the built-in **emulator** (`CONTISIGN_EMULATOR=true`, point
`CONTISIGN_BASE_URL` at `<APP_URL>/emulator/contisign`). Unlike the mock, this
runs the real HTTP client against a local fake — see **`docs/emulator.md`**.

A `register()` call always returns a `RegistrationResult` with an outcome of
**Success / Retryable / Permanent / Ambiguous** — never throws for expected API
errors — so the (coming) queue worker can decide retry vs. fail vs. review.
A transport failure *after* the datatemplate POST is classified **Ambiguous**
and routed to `requires_review`, never blind-retried (no duplicate registration).

### One decision to confirm: `registration_mode`

What a Gateway "registration" must complete is set in config and isolated in
the Real client:

| mode | steps | fit |
| --- | --- | --- |
| `nom151` (default) | upload → unikey → datatemplate(`OnlyNOM151=true`) | bulk unattended PDFs (conservation/timestamp) |
| `template_signatures` | all four incl. `/api/signs` | needs per-document signer data |
| `upload_only` | upload only | external id = returned path |

Confirming this against a live ContiSign test account is the next gating step;
it changes config only, not the rest of the system.

## Document state machine (authoritative in MySQL)

```
received → validating → queued → uploading → awaiting_confirmation → successful
                 │          │         │                │
                 ├─ failed  │         ├─ retry_scheduled ─┐
                 └─ requires_review    └─ requires_review  └→ (back to) queued
```

`DocumentStatus::canTransitionTo()` guards every move; the state machine (Phase
2) writes a `document_events` row per transition.

## Agent API (v1) — Phase 2 (reception pipeline)

Agents authenticate with a per-agent Sanctum token (ability `agent`); the
server always derives the client from the token and never trusts a client id
in the body.

| Method & path | Purpose |
| --- | --- |
| `POST /api/v1/agent/enroll` | Exchange a single-use code for a token + config (unauthenticated). |
| `GET  /api/v1/agent/configuration` | Full versioned config (agent refreshes on version change). |
| `POST /api/v1/agent/heartbeat` | Report status/counts; returns enabled, latest version, refresh?, reception open?, should-pause. |
| `POST /api/v1/agent/events` | Batch of local agent events (errors/notices). |
| `POST /api/v1/documents` | Receive one document. **Idempotent on `uuid`** (repeat → `duplicate:true`). |
| `POST /api/v1/documents/status` | Bounded batch status lookup (≤500 uuids). |
| `POST /api/v1/documents/acknowledge` | Agent confirms local archival (`archived` / `archive_failed`). |

Reception runs `received → validating → queued` (or `failed` with a clear
es-MX `rejected_reason`), stores the PDF to sharded private storage, computes
SHA-256, counts pages via Poppler, and returns promptly — **no ContiSign work
on the request** (that's Phase 3). Register the middleware alias is not needed;
routes reference `EnsureAgentActive` directly. Add
`App\Providers\ContiSignServiceProvider` to `bootstrap/providers.php`.

Try it end to end:

```bash
php artisan migrate --seed          # seeds a demo client + prints an enrollment code
php artisan serve
BASE=http://localhost:8000 CODE=<printed-code> ./docs/test-client.sh
```

## Processing engine — Phase 3 (queued → ContiSign)

Database-queue + cron, no Redis. Flow per document:

```
queued ─(gateway:dispatch, rate-limited)→ RegisterDocumentJob
  → uploading → awaiting_confirmation → successful           (+ external ids)
            ├→ retry_scheduled (backoff) ─→ queued ─…        (transient)
            ├→ failed                                        (permanent / retries exhausted)
            └→ requires_review                               (ambiguous — never auto-retried)
```

- **`gateway:dispatch`** (every minute) enforces per-minute rate limits
  (global + per client) and fair, priority-ordered round-robin across clients,
  honouring processing hours, per-client pause, daily caps and the minimum
  interval between uploads. It reads straight from MySQL, so pending work
  survives a cache/worker loss.
- **`RegisterDocumentJob`** holds a global + per-client concurrency slot
  (counting `Semaphore` over the cache) and a per-document lock, so a document
  is never registered twice even across multiple workers.
- **Retries** use exponential backoff with jitter up to the client's max, then
  `failed`. **Ambiguous** outcomes (sent but unconfirmed) go to
  `requires_review`. **Auto-pause** trips a global pause after a failure streak.
- **`gateway:recover`** (every 5 min) routes crashed-mid-flight documents to
  `requires_review`. **`gateway:prune`** (daily) applies retention.

To process documents locally (mock driver registers them as `CS-MOCK-…`):

```bash
php artisan gateway:dispatch                 # enqueue the queued docs
php artisan queue:work --stop-when-empty     # run the jobs (cron does this in prod)
```

`EmergencyControls` exposes the three switches (global processing pause,
per-client pause, reception pause) and the auto-pause; the Phase 5 panel wires
buttons to it. Every action is written to `audit_logs`.

## Panels — Phase 5 (admin + client portal, es-MX)

Both Blade interfaces are built from your mockups: the exact styling (including
the embedded fonts) is lifted verbatim into `public/css/contisign.css`, so the
visual identity is preserved and nothing loads from the internet (on-prem
friendly). They're wired to live data and the Phase 2/3 services.

- **Admin panel** (`/admin`, staff only): dashboard (live metrics, hourly
  chart, agent connectivity, ContiSign status), documents (search/filter/
  paginate, detail with attempts + full history, retry/cancel), clients
  (limits, pause/resume, generate enrollment code), agents (connectivity,
  enable/disable, revoke), process control (the three switches + emergency
  stop, wired to `EmergencyControls`), and the audit log.
- **Client portal** (`/portal`, client users): their own stats, documents and
  incidencias only — strict `client_id` isolation on every query.

Auth is session-based with role middleware (`EnsureStaff`, `EnsureClientUser`);
routes reference the middleware classes directly, so no alias registration is
needed. After `migrate --seed`:

```
php artisan serve
# Admin:   admin@contisign.local / password      → /admin
# Client:  cliente@contisign.local / password     → /portal
```

Make sure `public/css/contisign.css` is in place (it ships in this package) and
`App\Providers\ContiSignServiceProvider` is registered.

## Decisions locked

- **Registration mode: `nom151`** — bulk PDFs are registered for NOM-151
  conservation (upload → createUniKey → datatemplate `OnlyNOM151=true`). The
  datatemplate body for a pre-made PDF still needs one confirmation against a
  live ContiSign test; it's isolated in `RealContiSignClient`.
- **Queue stack: database + cron** (no Redis). Concurrency via atomic cache
  locks; worker via `queue:work` from cron.

## Windows agent — Phase 4

The client-side agent is a .NET 10 Windows Service under `agent/` — folder
watcher, DPAPI-protected credentials, SQLite tracking, concurrency-limited
upload, status sync with safe file moves, heartbeat with remote config, crash
recovery, and an installer (PowerShell + WiX MSI). See `agent/README.md` for
architecture and **`agent/INSTALL-WINDOWS.md`** for the step-by-step Windows
Service install (publish, enroll, verify, service-account notes for network
shares, update/uninstall, troubleshooting). It targets the exact agent API this
server exposes.

## Production readiness — Phase 6

- **Tests** (`tests/`, Pest): run `php artisan test`. Covers the reliability
  guarantees across phases 2–4 — idempotent reception, validation, the document
  state machine, retry/backoff, the four registration outcomes (via the mock),
  dispatcher rate limiting, auto-pause + emergency controls, client isolation,
  enrollment, crash recovery, and an `Http::fake` **contract test** for the
  NOM-151 ContiSign flow. Model factories are in `database/factories/`.
- **Deployment**: `DEPLOYMENT.md` — nginx, PHP-FPM, MySQL, the cron/systemd
  worker + scheduler, HTTPS, storage permissions, backup/recovery, go-live
  checklist.
- **Load test**: `docs/load-test.md` + `php artisan gateway:loadtest:seed` to
  drive the engine toward the ~256k-doc target with the mock driver.
- **ContiSign**: `docs/contisign-integration.md` — the one item to confirm
  against a live sandbox (the pre-made-PDF `datatemplate` body), isolated in
  `RealContiSignClient` and pinned by the contract test.

## Roadmap status

All six phases are built: foundation, reception, processing engine, the Windows
agent, both panels, and production readiness. The only thing between this and a
live run is confirming the NOM-151 `datatemplate` body against a ContiSign
sandbox and running a load test on real hardware.
```
