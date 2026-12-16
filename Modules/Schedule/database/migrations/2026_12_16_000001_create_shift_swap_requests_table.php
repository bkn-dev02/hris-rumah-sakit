<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('shift_swap_requests', function (Blueprint $table) {
            $table->id();
            $table->enum('type', ['cross_day', 'same_day'])->default('cross_day');
            $table->foreignId('requester_employee_id')->constrained('employees')->cascadeOnDelete();
            $table->foreignId('peer_employee_id')->constrained('employees')->cascadeOnDelete();
            $table->foreignId('requester_target_schedule_id')->nullable()->constrained('schedules')->nullOnDelete();
            $table->foreignId('requester_replacement_schedule_id')->nullable()->constrained('schedules')->nullOnDelete();
            $table->foreignId('requester_target_shift_id')->nullable()->constrained('shifts')->nullOnDelete();
            $table->foreignId('peer_replacement_shift_id')->nullable()->constrained('shifts')->nullOnDelete();
            $table->date('target_date');
            $table->date('replacement_date')->nullable();
            $table->enum('status', [
                'pending_peer',
                'pending_hrd',
                'approved',
                'rejected_peer',
                'rejected_hrd',
                'cancelled',
                'expired',
            ])->default('pending_peer');
            $table->string('reason', 500)->nullable();
            $table->string('peer_rejection_reason', 500)->nullable();
            $table->string('hrd_rejection_reason', 500)->nullable();
            $table->dateTime('peer_responded_at')->nullable();
            $table->foreignId('processed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('approved_at')->nullable();
            $table->timestamps();

            $table->index(['requester_employee_id', 'target_date']);
            $table->index(['peer_employee_id', 'status']);
            $table->index('status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('shift_swap_requests');
    }
};
