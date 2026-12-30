<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('agents', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('client_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('hostname')->nullable();
            $table->string('app_version')->nullable();

            // Hashed Sanctum token id lives in personal_access_tokens; we keep
            // the operational status + last-seen snapshot here for the panel.
            $table->string('status')->default('provisioning')->index();
            $table->unsignedInteger('applied_config_version')->default(0);
            $table->timestamp('last_heartbeat_at')->nullable()->index();

            // Last reported snapshot (cheap to read for the agents list).
            $table->unsignedInteger('pending_local_files')->default(0);
            $table->unsignedInteger('awaiting_result_files')->default(0);
            $table->unsignedBigInteger('available_disk_bytes')->nullable();

            $table->boolean('enabled')->default(true);
            $table->timestamps();
            $table->softDeletes();

            $table->index(['client_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('agents');
    }
};
