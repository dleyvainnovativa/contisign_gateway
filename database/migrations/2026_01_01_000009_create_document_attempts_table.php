<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // One row per ContiSign upload attempt — the audit trail that lets us
        // reconcile ambiguous outcomes instead of blindly retrying.
        Schema::create('document_attempts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('document_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('attempt_number');

            // What we sent / got back.
            $table->string('step')->nullable();          // upload_file|create_unikey|datatemplate|signs
            $table->string('outcome')->nullable();        // success|retryable|permanent|ambiguous
            $table->unsignedSmallInteger('http_status')->nullable();
            $table->string('external_document_id')->nullable();
            $table->string('error_code')->nullable();
            $table->text('error_message')->nullable();
            $table->unsignedInteger('duration_ms')->nullable();

            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();

            $table->index(['document_id', 'attempt_number']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('document_attempts');
    }
};
