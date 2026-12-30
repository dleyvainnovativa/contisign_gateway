# Load testing the processing engine

Goal from the spec: ~**256,667** documents at a configurable throughput, target
~**60 successful/min** over ~3 days, bounded by ContiSign capacity. This drives
worker count, rate limits, DB indexes and storage sizing. Run with the **mock**
driver to exercise the engine without hitting ContiSign.

## Seed queued documents

```bash
# mock driver only; inserts queued rows without real files
CONTISIGN_DRIVER=mock php artisan gateway:loadtest:seed 256667 --client=1
```

## Drive the engine

Raise the limits for the test (admin panel → Control, or `system_settings` /
client settings), then run dispatch + workers:

```bash
php artisan gateway:dispatch           # or let the scheduler do it each minute
php artisan queue:work --sleep=1 --tries=1   # run several in parallel
```

## Measure

```bash
# throughput over the last minute
watch -n5 "php artisan tinker --execute=\"echo \App\Models\Document::where('status','successful')->where('registered_at','>=',now()->subMinute())->count().' /min';\""
```

Or read the admin dashboard (ritmo actual, ETA) live.

## What to tune from the results

- **Workers**: add `queue:work` processes until the DB queue drains at the target
  rate. True concurrency is still capped by the `Semaphore` (global +
  per-client) and the per-minute rate limiters, so extra workers never exceed
  your configured ceilings.
- **Rate limits**: `max_uploads_per_minute` (global + per client) to match the
  real ContiSign ceiling — raise only once the live ceiling is known.
- **MySQL**: confirm the documents indexes (`client_id,status`;
  `status,created_at`; `next_retry_at`) keep dispatch queries fast at volume;
  watch the slow query log.
- **Storage**: project disk use (avg PDF size × volume) and set the backpressure
  floor (`GATEWAY_STORAGE_MIN_FREE_GB`) with headroom.
- **DB queue**: if the `jobs` table grows faster than it drains, you are
  worker-bound — add workers before raising dispatch rate.

> Hardware sizing and the real sustainable throughput must come from this test
> on representative hardware, not from assumptions.
