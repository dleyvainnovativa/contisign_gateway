<?php

/*
|--------------------------------------------------------------------------
| Gateway operational configuration (global defaults)
|--------------------------------------------------------------------------
| These are the DEFAULTS. Live values are stored in the system_settings
| table (global), the client_settings table (per client) and agent_settings
| (per agent), so operators can change them from the admin panel without a
| deploy. Read runtime values through the SettingsService, not config()
| directly — config() is only the seed/fallback.
*/

return [

    // --- Global kill switches (mirrored into system_settings on seed) ---
    'processing_enabled' => env('GATEWAY_PROCESSING_ENABLED', true),
    'reception_enabled'  => env('GATEWAY_RECEPTION_ENABLED', true),
    'emergency_stop'     => env('GATEWAY_EMERGENCY_STOP', false),

    // --- Global throughput ceilings (ContiSign-bound) ---
    'max_uploads_per_minute'  => env('GATEWAY_MAX_UPLOADS_PER_MINUTE', 60),
    'max_concurrent_uploads'  => env('GATEWAY_MAX_CONCURRENT_UPLOADS', 8),

    // --- Automatic suspension ---
    // Pause processing when this many consecutive failures occur in a window.
    'auto_pause' => [
        'failure_threshold' => env('GATEWAY_AUTOPAUSE_THRESHOLD', 25),
        'window_minutes'    => env('GATEWAY_AUTOPAUSE_WINDOW', 5),
    ],

    // --- Retry policy defaults (exponential backoff with jitter) ---
    'retry' => [
        'max_attempts' => env('GATEWAY_RETRY_MAX', 5),
        'base_seconds' => env('GATEWAY_RETRY_BASE', 30),
        'max_seconds'  => env('GATEWAY_RETRY_MAX_DELAY', 1800),
    ],

    // --- Storage ---
    'storage' => [
        // Disk (filesystems.php) that holds received PDFs. NEVER MySQL.
        'disk' => env('GATEWAY_STORAGE_DISK', 'documents'),
        // Stop accepting new documents when free space drops below this.
        'min_free_gb'    => env('GATEWAY_STORAGE_MIN_FREE_GB', 20),
        // Total cap for the documents disk; backpressure trips near it.
        'capacity_gb'    => env('GATEWAY_STORAGE_CAPACITY_GB', 2000),
        // Shard path: client/{client_id}/{Y}/{m}/{d}/{uuid-prefix}/{uuid}.pdf
        // Keeps any single directory well under a few thousand entries.
        'shard_prefix_len' => 2,
    ],

    // --- Retention / aggregation (scheduler) ---
    'retention' => [
        'heartbeats_days'      => env('GATEWAY_RETAIN_HEARTBEATS_DAYS', 7),
        'document_events_days' => env('GATEWAY_RETAIN_EVENTS_DAYS', 180),
        'archived_files_days'  => env('GATEWAY_RETAIN_FILES_DAYS', 0), // 0 = keep
    ],

    // --- Enrollment ---
    'enrollment' => [
        'code_ttl_minutes' => env('GATEWAY_ENROLL_TTL', 15),
    ],

    // --- Document validation defaults (overridable per client) ---
    'validation' => [
        'allowed_extensions' => ['pdf'],
        'max_file_mb'        => 15,
        'max_pages'          => 100,
        // Per spec: do NOT auto-reject on matching hash. Different business
        // records may legitimately share identical PDF content.
        'reject_duplicate_content' => false,
    ],
];
