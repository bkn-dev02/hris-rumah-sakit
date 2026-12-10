<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('users', 'name')) {
            Schema::table('users', function (Blueprint $table) {
                $table->string('name', 150)->nullable();
            });
        }

        if (! Schema::hasColumn('users', 'date_of_birth')) {
            Schema::table('users', function (Blueprint $table) {
                $table->date('date_of_birth')->nullable();
            });
        }

        if (! Schema::hasColumn('users', 'phone')) {
            Schema::table('users', function (Blueprint $table) {
                $table->string('phone', 20)->nullable();
            });
        }

        if (! Schema::hasColumn('users', 'is_self_registered')) {
            Schema::table('users', function (Blueprint $table) {
                $table->boolean('is_self_registered')->default(false);
            });
        }

        if (Schema::hasColumn('employees', 'name')) {
            DB::table('employees')
                ->select('id', 'user_id', 'name', 'date_of_birth', 'phone')
                ->orderBy('id')
                ->chunkById(200, function ($employees): void {
                    foreach ($employees as $employee) {
                        DB::table('users')
                            ->where('id', $employee->user_id)
                            ->update([
                                'name' => $employee->name,
                                'date_of_birth' => $employee->date_of_birth,
                                'phone' => filled($employee->phone) ? trim($employee->phone) : null,
                            ]);
                    }
                });
        }

        $duplicatePhones = DB::table('users')
            ->select('phone')
            ->whereNotNull('phone')
            ->groupBy('phone')
            ->havingRaw('COUNT(*) > 1')
            ->exists();

        if ($duplicatePhones) {
            throw new RuntimeException(
                'Cannot make users.phone unique: duplicate employee phone numbers exist. Resolve them before retrying this migration.'
            );
        }

        $phoneIndexExists = collect(Schema::getIndexes('users'))
            ->contains(fn (array $index) => $index['name'] === 'users_phone_unique');

        if (! $phoneIndexExists) {
            Schema::table('users', function (Blueprint $table) {
                $table->unique('phone');
            });
        }

        $employeeColumns = array_values(array_filter(
            ['name', 'date_of_birth', 'phone'],
            fn (string $column) => Schema::hasColumn('employees', $column)
        ));

        if ($employeeColumns !== []) {
            Schema::table('employees', function (Blueprint $table) use ($employeeColumns) {
                $table->dropColumn($employeeColumns);
            });
        }
    }

    public function down(): void
    {
        $employeeColumns = array_values(array_filter(
            ['name', 'date_of_birth', 'phone'],
            fn (string $column) => ! Schema::hasColumn('employees', $column)
        ));

        if ($employeeColumns !== []) {
            Schema::table('employees', function (Blueprint $table) use ($employeeColumns) {
                if (in_array('name', $employeeColumns, true)) {
                    $table->string('name', 150)->nullable();
                }

                if (in_array('date_of_birth', $employeeColumns, true)) {
                    $table->date('date_of_birth')->nullable();
                }

                if (in_array('phone', $employeeColumns, true)) {
                    $table->string('phone', 20)->nullable();
                }
            });
        }

        if (Schema::hasColumn('users', 'name')) {
            DB::table('employees')
                ->join('users', 'users.id', '=', 'employees.user_id')
                ->select('employees.id as employee_id', 'users.name', 'users.date_of_birth', 'users.phone')
                ->orderBy('employees.id')
                ->chunkById(200, function ($employees): void {
                    foreach ($employees as $employee) {
                        DB::table('employees')
                            ->where('id', $employee->employee_id)
                            ->update([
                                'name' => $employee->name,
                                'date_of_birth' => $employee->date_of_birth,
                                'phone' => $employee->phone,
                            ]);
                    }
                }, 'employees.id', 'employee_id');
        }

        $phoneIndexExists = collect(Schema::getIndexes('users'))
            ->contains(fn (array $index) => $index['name'] === 'users_phone_unique');

        if ($phoneIndexExists) {
            Schema::table('users', function (Blueprint $table) {
                $table->dropUnique('users_phone_unique');
            });
        }

        $userColumns = array_values(array_filter(
            ['name', 'date_of_birth', 'phone', 'is_self_registered'],
            fn (string $column) => Schema::hasColumn('users', $column)
        ));

        if ($userColumns !== []) {
            Schema::table('users', function (Blueprint $table) use ($userColumns) {
                $table->dropColumn($userColumns);
            });
        }
    }
};
