<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('hauling_plan_claims', function (Blueprint $table): void {
            $table->id();
            $table->uuid('plan_id');
            $table->uuid('organization_id');
            $table->uuid('actor_id');
            $table->uuid('owner_id')->nullable();
            $table->uuid('recipient_id')->nullable();
            $table->string('action', 20);
            $table->string('reason', 300)->nullable();
            $table->decimal('remaining', 18, 2);
            $table->index(['plan_id', 'id']);
            $table->foreign('plan_id')->references('id')->on('waste_hauling_plans')->restrictOnDelete();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        app(\App\Services\OperationalTransactionService::class)->run(function (): void {
            if (Schema::hasTable('hauling_plan_claims') && \Illuminate\Support\Facades\DB::table('hauling_plan_claims')->exists()) {
                throw new RuntimeException('Riwayat serah terima sudah ada. Nonaktifkan fitur tanpa menghapus tabel.');
            }
            Schema::dropIfExists('hauling_plan_claims');
        });
    }
};
