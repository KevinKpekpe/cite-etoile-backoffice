<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (! Schema::hasColumn('users', 'username')) {
            Schema::table('users', function (Blueprint $table): void {
                $table->string('username', 100)->nullable();
            });
        }

        if (! Schema::hasIndex('users', ['username'], 'unique')) {
            Schema::table('users', function (Blueprint $table): void {
                $table->unique('username');
            });
        }

        Schema::table('users', function (Blueprint $table): void {
            $table->boolean('must_change_username')->default(false);
        });

        Schema::create('customer_number_sequences', function (Blueprint $table): void {
            $table->unsignedSmallInteger('year')->primary();
            $table->unsignedInteger('last_number');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            // Preserve usernames, including those that existed before this migration.
            $table->dropColumn('must_change_username');
        });

        Schema::dropIfExists('customer_number_sequences');
    }
};
