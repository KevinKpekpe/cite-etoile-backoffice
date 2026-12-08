<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['payment_plans', 'subscriptions'] as $tableName) {
            Schema::table($tableName, function (Blueprint $table): void {
                $table->boolean('includes_construction')->default(false);
            });
        }
    }

    public function down(): void
    {
        foreach (['subscriptions', 'payment_plans'] as $tableName) {
            Schema::table($tableName, function (Blueprint $table): void {
                $table->dropColumn('includes_construction');
            });
        }
    }
};
