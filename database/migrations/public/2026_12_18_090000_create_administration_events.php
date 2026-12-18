<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('public.administration_events')) {
            Schema::create('public.administration_events', function (Blueprint $table): void {
                $table->uuid('id')->primary();
                $table->uuid('actor_id');
                $table->string('actor_name');
                $table->string('actor_role')->nullable();
                $table->uuid('target_id');
                $table->string('target_name');
                $table->string('action');
                $table->jsonb('changes');
                $table->timestampTz('created_at')->index();
            });
        }
    }

    public function down(): void
    {
        if (\App\Models\AdministrationEvent::query()->exists()) {
            throw new RuntimeException('Riwayat administrasi tidak boleh dihapus.');
        }
        Schema::dropIfExists('public.administration_events');
    }
};
