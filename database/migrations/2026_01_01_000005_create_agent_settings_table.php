<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('agent_settings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('agent_id')->constrained()->cascadeOnDelete();

            // Local folders on the Windows host (remotely managed).
            $table->string('pending_path')->nullable();
            $table->string('processing_path')->nullable();
            $table->string('successful_path')->nullable();
            $table->string('error_path')->nullable();

            // Intervals (seconds).
            $table->unsignedInteger('scan_interval')->default(30);
            $table->unsignedInteger('status_check_interval')->default(60);
            $table->unsignedInteger('heartbeat_interval')->default(30);

            // Local concurrency when submitting to the Gateway.
            $table->unsignedInteger('max_concurrent_submissions')->default(2);

            $table->boolean('enabled')->default(true);

            // Bumped on every change; the agent refreshes config when it differs
            // from its applied_config_version.
            $table->unsignedInteger('config_version')->default(1);

            $table->timestamps();
            $table->unique('agent_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('agent_settings');
    }
};
