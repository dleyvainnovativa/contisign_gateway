<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('documents', function (Blueprint $table) {
            $table->id();
            // Client-generated, persistent. The idempotency key: a repeat
            // submission of the same uuid returns the existing record.
            $table->uuid('uuid')->unique();

            $table->foreignId('client_id')->constrained()->cascadeOnDelete();
            $table->foreignId('agent_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('template_id')->nullable()->constrained()->nullOnDelete();

            // File identity.
            $table->string('original_filename');
            $table->text('original_relative_path')->nullable();
            $table->text('storage_path')->nullable();
            $table->string('mime_type')->nullable();
            $table->unsignedBigInteger('file_size')->default(0);
            $table->char('sha256', 64)->nullable();
            $table->unsignedInteger('page_count')->nullable();

            // State.
            $table->string('status')->default('received');

            // ContiSign external identifiers.
            $table->string('external_document_id')->nullable()->index();
            $table->string('external_unikey')->nullable();
            $table->string('external_contract_id')->nullable();
            $table->string('external_person_id')->nullable();

            // Processing bookkeeping.
            $table->unsignedInteger('upload_attempts')->default(0);
            $table->string('last_error_code')->nullable();
            $table->text('last_error_message')->nullable();
            $table->string('rejected_reason')->nullable();
            $table->timestamp('next_retry_at')->nullable()->index();

            // Dedup bookkeeping (content hash match; policy-driven).
            $table->foreignId('duplicate_of')->nullable()->constrained('documents')->nullOnDelete();

            // Lifecycle timestamps.
            $table->timestamp('received_at')->nullable();
            $table->timestamp('registered_at')->nullable();   // confirmed by ContiSign
            $table->timestamp('archived_at')->nullable();      // agent confirmed local move
            $table->timestamps();

            // High-volume filtering indexes.
            $table->index(['client_id', 'status']);
            $table->index(['agent_id', 'status']);
            $table->index(['status', 'created_at']);
            $table->index(['client_id', 'sha256']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('documents');
    }
};
