<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('agent_enrollments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('client_id')->constrained()->cascadeOnDelete();
            // Set once the code is redeemed and the agent record is created.
            $table->foreignId('agent_id')->nullable()->constrained()->nullOnDelete();

            // Single-use enrollment code. Stored HASHED; the plaintext is shown
            // to the admin once at creation and never persisted.
            $table->string('code_hash')->unique();

            $table->timestamp('expires_at')->index();
            $table->timestamp('redeemed_at')->nullable();
            $table->string('redeemed_ip')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();

            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('agent_enrollments');
    }
};
