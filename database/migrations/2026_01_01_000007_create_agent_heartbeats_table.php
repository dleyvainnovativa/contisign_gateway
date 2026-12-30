<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // High-volume, short-retention table. Pruned/aggregated by the
        // scheduler (gateway.retention.heartbeats_days).
        Schema::create('agent_heartbeats', function (Blueprint $table) {
            $table->id();
            $table->foreignId('agent_id')->constrained()->cascadeOnDelete();
            $table->string('app_version')->nullable();
            $table->unsignedInteger('config_version')->nullable();
            $table->string('reported_status')->nullable();
            $table->unsignedInteger('pending_local_files')->default(0);
            $table->unsignedInteger('awaiting_result_files')->default(0);
            $table->unsignedBigInteger('available_disk_bytes')->nullable();
            $table->boolean('folders_accessible')->default(true);
            $table->unsignedInteger('uptime_seconds')->nullable();
            $table->json('recent_errors')->nullable();
            $table->timestamp('received_at')->index();
            // No updated_at needed; append-only.
            $table->index(['agent_id', 'received_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('agent_heartbeats');
    }
};
