<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Extends Laravel's default users table. Client-portal users are scoped
        // to a client_id; staff (admin/operator) have a null client_id.
        Schema::table('users', function (Blueprint $table) {
            $table->string('role')->default('operator')->after('email');
            $table->foreignId('client_id')->nullable()->after('role')
                  ->constrained()->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('client_id');
            $table->dropColumn('role');
        });
    }
};
