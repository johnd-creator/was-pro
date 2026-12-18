<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('waste_hauling_plans', function (Blueprint $table): void {
            $table->string('group_number')->nullable()->index();
            $table->date('requested_date')->nullable();
            $table->uuid('schedule_request_id')->nullable();
            $table->text('reschedule_reason')->nullable();
            $table->string('schedule_decision')->nullable();
            $table->text('schedule_note')->nullable();
        });
    }

    public function down(): void
    {
        if (\App\Models\WasteHaulingPlan::withTrashed()->whereNotNull('group_number')->orWhereNotNull('schedule_request_id')->exists()) {
            throw new RuntimeException('Riwayat jadwal masih digunakan.');
        }
        Schema::table('waste_hauling_plans', function (Blueprint $table): void {
            $table->dropColumn(['group_number', 'requested_date', 'schedule_request_id', 'reschedule_reason', 'schedule_decision', 'schedule_note']);
        });
    }
};
