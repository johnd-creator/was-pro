<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('geo_settings', function (Blueprint $table): void {
            $table->id();
            $table->jsonb('settings');
            $table->uuid('actor_id');
            $table->timestamps();
        });
        Schema::create('operational_geotags', function (Blueprint $table): void {
            $table->id();
            $table->string('event');
            $table->uuid('reference_id');
            $table->uuid('actor_id');
            $table->string('method');
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();
            $table->decimal('accuracy', 10, 2)->nullable();
            $table->timestamp('captured_at')->nullable();
            $table->string('quality');
            $table->jsonb('area')->nullable();
            $table->text('reason')->nullable();
            $table->string('photo')->nullable();
            $table->timestamps();
            $table->index(['reference_id', 'event', 'id']);
            $table->index(['event', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('operational_geotags');
        Schema::dropIfExists('geo_settings');
    }
};
