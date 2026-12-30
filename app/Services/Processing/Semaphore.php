<?php

namespace App\Services\Processing;

use Illuminate\Support\Facades\Cache;

/*
|--------------------------------------------------------------------------
| Semaphore — a counting semaphore over the cache (no Redis required)
|--------------------------------------------------------------------------
| Gives N concurrent "slots" for a named resource using atomic Cache::add on
| the database cache store. Each slot has a TTL so a crashed holder's slot is
| reclaimed automatically. Used for global and per-client upload concurrency.
*/
class Semaphore
{
    public function __construct(private readonly int $ttl = 180) {}

    /** Try to grab a free slot; returns the slot token, or null if all taken. */
    public function acquire(string $name, int $max): ?string
    {
        $max = max(1, $max);
        for ($i = 0; $i < $max; $i++) {
            if (Cache::add($this->key($name, $i), now()->timestamp, $this->ttl)) {
                return (string) $i;
            }
        }
        return null;
    }

    public function release(string $name, string $slot): void
    {
        Cache::forget($this->key($name, $slot));
    }

    /** Count currently-held slots (best-effort, for dashboards). */
    public function inUse(string $name, int $max): int
    {
        $count = 0;
        for ($i = 0; $i < max(1, $max); $i++) {
            if (Cache::has($this->key($name, $i))) {
                $count++;
            }
        }
        return $count;
    }

    private function key(string $name, int $slot): string
    {
        return "sem:{$name}:{$slot}";
    }
}
