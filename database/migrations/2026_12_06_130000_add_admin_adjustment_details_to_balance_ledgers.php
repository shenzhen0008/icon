<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('balance_ledgers', function (Blueprint $table): void {
            $table->unsignedBigInteger('admin_user_id')->nullable()->after('after_balance');
            $table->string('admin_trade_type', 64)->nullable()->after('admin_user_id');
            $table->string('admin_trade_content')->nullable()->after('admin_trade_type');
            $table->string('admin_income_product_name')->nullable()->after('admin_trade_content');
            $table->index('admin_user_id');
        });
    }

    public function down(): void
    {
        Schema::table('balance_ledgers', function (Blueprint $table): void {
            $table->dropIndex(['admin_user_id']);
            $table->dropColumn(['admin_user_id', 'admin_trade_type', 'admin_trade_content', 'admin_income_product_name']);
        });
    }
};
