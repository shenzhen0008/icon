<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('positions', function (Blueprint $table): void {
            $table->dateTime('frozen_at', 6)->nullable();
            $table->dateTime('current_expires_at', 6)->nullable();
        });

        Schema::create('position_freeze_logs', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('position_id');
            $table->unsignedBigInteger('admin_user_id');
            $table->string('action', 16);
            $table->string('reason', 500)->nullable();
            $table->dateTime('action_at', 6);
            $table->dateTime('effective_expires_at', 6);
            $table->index(['position_id', 'action_at', 'id'], 'position_freeze_history_index');
        });

        Schema::create('settlement_batches', function (Blueprint $table): void {
            $table->id();
            $table->date('settlement_date')->unique();
            $table->dateTime('evaluated_at', 6);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('settlement_batches');
        Schema::dropIfExists('position_freeze_logs');
        Schema::table('positions', function (Blueprint $table): void {
            $table->dropColumn(['frozen_at', 'current_expires_at']);
        });
    }
};
