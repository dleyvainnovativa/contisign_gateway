<?php

namespace App\Services\Settings;

use App\Models\SystemSetting;
use Illuminate\Support\Facades\Cache;

/*
|--------------------------------------------------------------------------
| SettingsService — runtime global settings (DB-backed, cached)
|--------------------------------------------------------------------------
| Live global values live in system_settings; config('gateway.*') is only the
| seed/fallback. Read everything operational through here so operators can
| change limits and kill switches from the panel without a deploy.
*/
class SettingsService
{
    private const CACHE_KEY = 'gateway.system_settings';

    /** @return array<string,mixed> */
    private function all(): array
    {
        return Cache::rememberForever(self::CACHE_KEY, function () {
            return SystemSetting::query()->pluck('value', 'key')->all();
        });
    }

    public function get(string $key, mixed $default = null): mixed
    {
        $all = $this->all();
        return array_key_exists($key, $all) ? $all[$key] : config("gateway.$key", $default);
    }

    public function set(string $key, mixed $value): void
    {
        SystemSetting::updateOrCreate(['key' => $key], ['value' => $value]);
        Cache::forget(self::CACHE_KEY);
    }

    public function flush(): void
    {
        Cache::forget(self::CACHE_KEY);
    }

    /* ---- Convenience accessors for the kill switches ---- */

    public function processingEnabled(): bool
    {
        return (bool) $this->get('processing_enabled', true) && ! $this->emergencyStop();
    }

    public function receptionEnabled(): bool
    {
        return (bool) $this->get('reception_enabled', true) && ! $this->emergencyStop();
    }

    public function emergencyStop(): bool
    {
        return (bool) $this->get('emergency_stop', false);
    }

    public function maxUploadsPerMinute(): int
    {
        return (int) $this->get('max_uploads_per_minute', 60);
    }

    public function maxConcurrentUploads(): int
    {
        return (int) $this->get('max_concurrent_uploads', 8);
    }
}
