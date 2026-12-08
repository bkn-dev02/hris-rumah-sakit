<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('overtime_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained('employees')->cascadeOnDelete();
            $table->date('overtime_date');
            $table->time('start_time');
            $table->time('end_time');
            $table->unsignedInteger('duration_minutes');
            $table->text('reason');
            $table->char('period_month', 7);
            $table->enum('status', ['pending', 'approved', 'rejected', 'expired'])->default('pending');
            $table->decimal('approved_amount', 12, 2)->nullable();
            $table->text('reject_note')->nullable();
            $table->foreignId('processed_by')->nullable()->constrained('employees')->nullOnDelete();
            $table->dateTime('processed_at')->nullable();
            $table->dateTime('expires_at');
            $table->timestamps();

            $table->unique(['employee_id', 'overtime_date']);
            $table->index(['period_month', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('overtime_requests');
    }
};
