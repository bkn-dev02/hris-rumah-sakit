<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sp_candidates', function (Blueprint $table) {
            $table->foreignId('shift_id')->nullable()->change();
            $table->string('source', 20)->default('attendance')->after('department_id');
            $table->text('violation_description')->nullable()->after('source');
        });
    }

    public function down(): void
    {
        if (DB::table('sp_candidates')->where('source', 'manual')->exists()) {
            throw new \RuntimeException('Tidak dapat membatalkan fitur SP manual selama riwayat SP manual masih ada.');
        }

        Schema::table('sp_candidates', function (Blueprint $table) {
            $table->dropColumn(['source', 'violation_description']);
            $table->foreignId('shift_id')->nullable(false)->change();
        });
    }
};
