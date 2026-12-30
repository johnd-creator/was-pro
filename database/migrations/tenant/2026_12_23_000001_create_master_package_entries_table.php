<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('master_package_entries', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('package_key', 100);
            $table->string('package_version', 32);
            $table->string('entry_key', 120);
            $table->string('entity_type', 64);
            $table->uuid('local_id');
            $table->uuid('applied_by')->nullable();
            $table->timestamp('applied_at');
            $table->timestamps();

            $table->unique(['package_key', 'entry_key']);
            $table->index(['entity_type', 'local_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('master_package_entries');
    }
};
