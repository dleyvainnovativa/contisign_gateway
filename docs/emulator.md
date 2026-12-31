# ContiSign Emulator — test the full pipeline without ContiSign

The Gateway ships with a built-in **ContiSign emulator**: a fake ContiSign API
served by the app itself that speaks the exact request/response shapes
`RealContiSignClient` and `ContisignAuthService` expect. It lets you exercise
the complete `CONTISIGN_DRIVER=real` code path — token caching, 401 re-auth,
`uploaddocumentfile` → `createUniKey` → `datatemplate` → `signs`, and the
retryable / permanent / **ambiguous** classification — end to end, without ever
touching the live ContiSign service.

This is **not** the `mock` driver. The mock driver (`CONTISIGN_DRIVER=mock`)
short-circuits the client in-process and never makes HTTP calls. The emulator
runs the *real* HTTP client against a local fake, so network behaviour, auth
headers, multipart upload, retries and JSON parsing are all genuinely tested.

## Enable it

In `.env` (local or staging only):

```dotenv
CONTISIGN_DRIVER=real
CONTISIGN_EMULATOR=true
CONTISIGN_BASE_URL="${APP_URL}/emulator/contisign"

# Credentials can be anything — the emulator accepts any non-empty values.
CONTISIGN_EMAIL=emulator@example.test
CONTISIGN_PASSWORD=emulator
CONTISIGN_ID=1

# Optional: add artificial latency (ms) per step to mimic a slow API.
CONTISIGN_EMULATOR_LATENCY=0
```

Then clear config cache so the routes register:

```bash
php artisan config:clear
php artisan route:clear
```

The emulator endpoints appear under `/emulator/contisign/...`:

```bash
php artisan route:list | grep emulator
```

### Safety

The routes are registered by `ContiSignServiceProvider::boot()` **only** when
`contisign.emulator.enabled` is true **and** `app()->isProduction()` is false.
Leaving `CONTISIGN_EMULATOR=true` in a production environment does nothing — the
routes refuse to load. Keep `APP_ENV=production` set on the live server.

## Run documents through it

1. Start the app and a queue worker (database queue + cron, per the standard
   stack):

   ```bash
   php artisan serve                 # or your nginx/Apache vhost
   php artisan queue:work --queue=registrations --stop-when-empty
   ```

2. Drop PDFs into a client's reception folder (or push them from a Windows
   agent). They flow through validation → queue → the real client → the
   emulator, and land in `successful` with an external id like
   `EMU-DOC-7FK3QA9P`.

3. Watch them in the admin panel (Documentos) or via:

   ```bash
   php artisan gateway:dispatch     # kick the dispatcher once
   ```

## Failure injection

The emulator steers its behaviour by **markers in the document name** — put any
of these anywhere in the file/document name to force that outcome:

| Marker in document name | Emulated response | Gateway result |
|---|---|---|
| `EMU_UPLOAD_FAIL` | `uploaddocumentfile` → HTTP 500 | retryable (nothing registered yet) |
| `EMU_RETRY` | `datatemplate` → HTTP 503 | retryable → `retry_scheduled` |
| `EMU_FAIL` | `datatemplate` → HTTP 422 | permanent → `failed` |
| `EMU_AMBIG` | `datatemplate` → HTTP 200 with **no id** | **ambiguous** → `requires_review` |
| *(none)* | full success | `successful`, id `EMU-DOC-XXXXXXXX` |

For example, a file named `contrato-EMU_AMBIG.pdf` verifies that an ambiguous
ContiSign outcome correctly parks the document in `requires_review` and is never
blind-retried — the single most important safety property of the pipeline.

To simulate a slow ContiSign, set `CONTISIGN_EMULATOR_LATENCY=1500` (1.5 s per
step) and watch the semaphore/concurrency limits and timeouts behave.

## Smoke-test the endpoints directly

```bash
# 1. sign in
TOKEN=$(curl -s -X POST "$APP_URL/emulator/contisign/api/auth/signin" \
  -H 'Accept: application/json' \
  --form-string 'email=emulator@example.test' --form-string 'password=emulator' \
  | php -r 'echo json_decode(file_get_contents("php://stdin"))->token;')

# 2. datatemplate (success)
curl -s -X POST "$APP_URL/emulator/contisign/api/datatemplate" \
  -H "Authorization: $TOKEN" -H 'Accept: application/json' \
  -H 'Content-Type: application/json' \
  -d '{"DocumentName":"demo.pdf","OnlyNOM151":true}'

# 3. datatemplate (ambiguous — returns no id)
curl -s -X POST "$APP_URL/emulator/contisign/api/datatemplate" \
  -H "Authorization: $TOKEN" -H 'Accept: application/json' \
  -H 'Content-Type: application/json' \
  -d '{"DocumentName":"demo-EMU_AMBIG.pdf"}'
```

## Going live

When you are ready to point at real ContiSign, flip three env vars and clear
config — no code changes:

```dotenv
CONTISIGN_EMULATOR=false
CONTISIGN_BASE_URL=https://apidev.contisign.com.mx   # then the prod URL
CONTISIGN_EMAIL=...          # real credentials
CONTISIGN_PASSWORD=...
CONTISIGN_ID=...
```

The one thing the emulator cannot confirm for you is the exact `datatemplate`
body ContiSign expects for a **pre-made PDF** under NOM-151 (the documented open
decision in `RealContiSignClient`). Validate that against a real ContiSign test
account before go-live; everything else in the pipeline is already proven by the
emulator run.
