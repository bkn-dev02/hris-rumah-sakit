<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('salary_histories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained('employees')->restrictOnDelete();
            $table->decimal('amount', 14, 2);
            $table->date('effective_from');
            $table->foreignId('recorded_by')->nullable()->constrained('employees')->nullOnDelete();
            $table->text('note')->nullable();
            $table->timestamps();

            $table->index(['employee_id', 'effective_from']);
        });

        Schema::create('salary_allowance_types', function (Blueprint $table) {
            $table->id();
            $table->string('code', 60)->unique();
            $table->string('name', 120);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('salary_allowance_changes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained('employees')->restrictOnDelete();
            $table->foreignId('allowance_type_id')->constrained('salary_allowance_types')->restrictOnDelete();
            $table->enum('action', ['set', 'remove']);
            $table->decimal('amount', 14, 2)->nullable();
            $table->date('effective_from');
            $table->foreignId('recorded_by')->nullable()->constrained('employees')->nullOnDelete();
            $table->text('note')->nullable();
            $table->timestamps();

            $table->index(['employee_id', 'allowance_type_id', 'effective_from'], 'salary_allowance_history_lookup');
        });

        Schema::create('salary_deduction_types', function (Blueprint $table) {
            $table->id();
            $table->string('code', 60)->unique();
            $table->string('name', 120);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('salary_slips', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained('employees')->restrictOnDelete();
            $table->char('period_month', 7);
            $table->enum('status', ['draft', 'published'])->default('draft');
            $table->decimal('base_salary', 14, 2);
            $table->decimal('total_allowances', 14, 2)->default(0);
            $table->decimal('total_overtime', 14, 2)->default(0);
            $table->decimal('total_deductions', 14, 2)->default(0);
            $table->foreignId('prepared_by')->nullable()->constrained('employees')->nullOnDelete();
            $table->foreignId('published_by')->nullable()->constrained('employees')->nullOnDelete();
            $table->dateTime('published_at')->nullable();
            $table->timestamps();

            $table->unique(['employee_id', 'period_month']);
            $table->index(['period_month', 'status']);
        });

        Schema::create('salary_slip_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('salary_slip_id')->constrained('salary_slips')->cascadeOnDelete();
            $table->enum('item_type', ['allowance', 'overtime', 'deduction']);
            $table->string('name', 150);
            $table->decimal('amount', 14, 2);
            $table->text('note')->nullable();
            $table->string('source_type', 80)->nullable();
            $table->unsignedBigInteger('source_id')->nullable();
            $table->date('source_date')->nullable();
            $table->timestamps();

            $table->index(['salary_slip_id', 'item_type']);
            $table->index(['source_type', 'source_id']);
        });

        Schema::create('salary_slip_adjustments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('salary_slip_id')->constrained('salary_slips')->restrictOnDelete();
            $table->decimal('amount', 14, 2);
            $table->text('note');
            $table->foreignId('recorded_by')->nullable()->constrained('employees')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('salary_slip_adjustments');
        Schema::dropIfExists('salary_slip_items');
        Schema::dropIfExists('salary_slips');
        Schema::dropIfExists('salary_deduction_types');
        Schema::dropIfExists('salary_allowance_changes');
        Schema::dropIfExists('salary_allowance_types');
        Schema::dropIfExists('salary_histories');
    }
};
