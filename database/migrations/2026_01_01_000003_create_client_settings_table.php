<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('client_settings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('client_id')->constrained()->cascadeOnDelete();
            $table->foreignId('assigned_template_id')->nullable()->constrained('templates')->nullOnDelete();

            // Processing limits (per client; shared by all its agents).
            $table->unsignedInteger('max_uploads_per_minute')->default(30);
            $table->unsignedInteger('min_interval_seconds')->default(2);
            $table->unsignedInteger('max_concurrent_uploads')->default(4);
            $table->unsignedInteger('max_daily_uploads')->nullable();

            // Allowed processing window (null = 24/7). Stored as HH:MM strings.
            $table->time('processing_hours_start')->nullable();
            $table->time('processing_hours_end')->nullable();

            // Validation overrides.
            $table->json('allowed_extensions')->nullable();      // ["pdf"]
            $table->unsignedInteger('max_file_mb')->default(15);
            $table->unsignedInteger('max_pages')->default(100);
            $table->boolean('reject_duplicate_content')->default(false);

            // Retry + priority.
            $table->unsignedInteger('max_retry_attempts')->default(5);
            $table->unsignedInteger('retry_base_seconds')->default(30);
            $table->unsignedSmallInteger('priority')->default(100); // lower = higher priority

            // Per-client pause (independent of the global switch).
            $table->boolean('processing_paused')->default(false);

            $table->timestamps();
            $table->unique('client_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('client_settings');
    }
};
