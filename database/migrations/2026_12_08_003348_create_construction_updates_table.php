<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('construction_updates', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('subscription_id')->constrained()->cascadeOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('published_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('title', 150);
            $table->text('description');
            $table->date('work_date');
            $table->unsignedTinyInteger('progress');
            $table->string('status', 30);
            $table->date('started_at')->nullable();
            $table->date('estimated_delivery_at')->nullable();
            $table->text('next_step')->nullable();
            $table->text('regression_reason')->nullable();
            $table->json('photos')->nullable();
            $table->timestamp('published_at')->nullable();
            $table->unsignedInteger('publication_order')->nullable();
            $table->unique(['subscription_id', 'publication_order']);
            $table->timestamps();
            $table->index(['subscription_id', 'published_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('construction_updates');
    }
};
