<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('salary_slip_items', function (Blueprint $table) {
            $table->unsignedBigInteger('component_id')->nullable();
            $table->index(['item_type', 'component_id'], 'salary_item_component_lookup');
        });

        DB::table('salary_slip_items')
            ->whereIn('item_type', ['allowance', 'deduction'])
            ->orderBy('id')
            ->chunkById(500, function ($items) {
                foreach ($items as $item) {
                    $componentId = $item->item_type === 'deduction'
                        ? $item->source_id
                        : DB::table('salary_allowance_changes')
                            ->where('id', $item->source_id)
                            ->value('allowance_type_id');

                    if ($componentId !== null) {
                        DB::table('salary_slip_items')
                            ->where('id', $item->id)
                            ->update(['component_id' => $componentId]);
                    }
                }
            });
    }

    public function down(): void
    {
        Schema::table('salary_slip_items', function (Blueprint $table) {
            $table->dropIndex('salary_item_component_lookup');
            $table->dropColumn('component_id');
        });
    }
};
