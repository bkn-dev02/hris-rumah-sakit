<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('schedule_change_notifications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('ijin_request_id')->constrained('ijin_requests')->cascadeOnDelete();
            $table->dateTime('read_at')->nullable();
            $table->timestamps();

            $table->unique(['user_id', 'ijin_request_id']);
            $table->index(['user_id', 'read_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('schedule_change_notifications');
    }
};
