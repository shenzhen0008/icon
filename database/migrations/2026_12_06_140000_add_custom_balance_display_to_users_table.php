<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->string('custom_balance_label')->nullable()->after('balance');
            $table->decimal('custom_balance_amount', 16, 2)->nullable()->after('custom_balance_label');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn(['custom_balance_label', 'custom_balance_amount']);
        });
    }
};
