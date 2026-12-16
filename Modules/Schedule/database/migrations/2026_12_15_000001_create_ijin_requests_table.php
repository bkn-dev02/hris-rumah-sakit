<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ijin_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained('employees')->cascadeOnDelete();
            $table->foreignId('target_schedule_id')->constrained('schedules')->cascadeOnDelete();
            $table->foreignId('replacement_schedule_id')->constrained('schedules')->cascadeOnDelete();
            $table->foreignId('replacement_shift_id')->nullable()->constrained('shifts')->restrictOnDelete();
            $table->date('target_date');
            $table->date('replacement_date');
            $table->enum('status', ['pending', 'approved', 'rejected'])->default('pending');
            $table->text('reason')->nullable();
            $table->text('rejection_reason')->nullable();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('approved_at')->nullable();
            $table->timestamps();

            $table->index(['employee_id', 'target_date']);
            $table->index('status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ijin_requests');
    }
};
