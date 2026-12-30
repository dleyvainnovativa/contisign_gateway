# ContiSign integration — the one open item

Everything in the Gateway is complete and tested against a **mock** ContiSign
driver. One detail must be confirmed against a live ContiSign sandbox before
switching `CONTISIGN_DRIVER=real`: the exact `datatemplate` request body for
registering a **pre-made PDF** under NOM-151 conservation.

## What we know (from your production Sistemas Contino integration)

The real per-document sequence and auth are proven and reused verbatim:

1. `POST /api/auth/signin` → bearer token (`expiresIn`), cached + refreshed early.
2. `POST /api/uploaddocumentfile` (multipart, `type=annexed`) → `{ImageUrl, path}`.
3. `POST /api/createUniKey` → `{UniKey, contractId, personId}`.
4. `POST /api/datatemplate` → `{id}` = the external document id.
5. `POST /api/signs` (only for the signature flow).

## What to confirm

In the Sistemas Contino flow the document is **template-rendered** (`html` +
`DataTemplates`). The Gateway instead registers an **already-existing PDF**. So
for `registration_mode=nom151`, confirm with a ContiSign sandbox:

- Does the pre-made PDF ride as `documentUrl` (the uploaded `path`), as an entry
  in `annexed`, or both? `RealContiSignClient::createDataTemplate()` currently
  sends both — trim to whatever ContiSign actually requires.
- Is `OnlyNOM151 = true` the correct flag for conservation-only (no signers),
  and does it return a usable document `id`?
- Does ContiSign expose **any** lookup to reconcile a document by our reference?
  If yes, implement it in `RealContiSignClient::reconcile()`; if no, ambiguous
  outcomes correctly stay in `requires_review` (already the default).
- Error taxonomy: which HTTP codes are retryable vs permanent, and the
  rate-limit response shape (`429` / `Retry-After`). Update
  `RealContiSignClient::classify()` if it differs.

## Where to change it

Everything is isolated in **one file**:
`app/Services/Contisign/RealContiSignClient.php`. The queue, retries,
reconciliation, state machine and panels are all independent of this.

## How to validate

1. Point `CONTISIGN_BASE_URL` at the sandbox; set credentials.
2. Update `createDataTemplate()` to the confirmed body.
3. Update `tests/Feature/ContiSignContractTest.php` to match — it is the
   executable spec for this contract (`Http::fake` asserting the request shape).
4. Run `php artisan test --filter=ContiSign`.
5. Switch `CONTISIGN_DRIVER=real` and register a **small** real batch before
   turning agents loose.
