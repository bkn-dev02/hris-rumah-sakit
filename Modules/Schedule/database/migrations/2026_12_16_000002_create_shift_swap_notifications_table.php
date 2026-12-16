<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('shift_swap_notifications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('shift_swap_request_id')->constrained('shift_swap_requests')->cascadeOnDelete();
            $table->enum('type', [
                'request_received',
                'peer_accepted',
                'peer_rejected',
                'hrd_approved',
                'hrd_rejected',
            ]);
            $table->dateTime('read_at')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'read_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('shift_swap_notifications');
    }
};
