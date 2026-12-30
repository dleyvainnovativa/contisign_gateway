<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('templates', function (Blueprint $table) {
            $table->id();
            // Null client_id = global template usable by any client.
            $table->foreignId('client_id')->nullable()->constrained()->nullOnDelete();
            $table->string('name');
            // The ContiSign-side template id (uuid string from the panel export).
            $table->string('contisign_template_id')->nullable()->index();
            // Optional stored template JSON path (storage/app/...), for the
            // template_signatures registration mode.
            $table->string('json_path')->nullable();
            $table->boolean('active')->default(true);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('templates');
    }
};
