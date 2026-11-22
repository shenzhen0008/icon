<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('position_freeze_logs', function (Blueprint $table): void {
            $table->string('status_label', 12)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('position_freeze_logs', function (Blueprint $table): void {
            $table->dropColumn('status_label');
        });
    }
};
