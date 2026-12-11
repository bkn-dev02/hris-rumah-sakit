<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('name', 150)
                ->nullable()
                ->after('slug')
                ->change();
            $table->string('phone', 20)
                ->nullable()
                ->after('password')
                ->change();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('name', 150)
                ->nullable()
                ->after('deleted_at')
                ->change();
            $table->string('phone', 20)
                ->nullable()
                ->after('date_of_birth')
                ->change();
        });
    }
};
