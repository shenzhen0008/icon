<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('position_freeze_logs', function (Blueprint $table): void {
            $table->string('detail_status_label', 50)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('position_freeze_logs', function (Blueprint $table): void {
            $table->dropColumn('detail_status_label');
        });
    }
};
