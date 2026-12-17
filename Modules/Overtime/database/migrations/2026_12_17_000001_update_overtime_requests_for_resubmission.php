<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('overtime_requests', function (Blueprint $table) {
            $table->dropForeign(['employee_id']);
        });

        Schema::table('overtime_requests', function (Blueprint $table) {
            $table->dropUnique(['employee_id', 'overtime_date']);
            $table->index(['employee_id', 'overtime_date'], 'overtime_requests_employee_date_index');
        });

        Schema::table('overtime_requests', function (Blueprint $table) {
            $table->foreign('employee_id')->references('id')->on('employees')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('overtime_requests', function (Blueprint $table) {
            $table->dropForeign(['employee_id']);
        });

        Schema::table('overtime_requests', function (Blueprint $table) {
            $table->dropIndex('overtime_requests_employee_date_index');
            $table->unique(['employee_id', 'overtime_date']);
        });

        Schema::table('overtime_requests', function (Blueprint $table) {
            $table->foreign('employee_id')->references('id')->on('employees')->cascadeOnDelete();
        });
    }
};
