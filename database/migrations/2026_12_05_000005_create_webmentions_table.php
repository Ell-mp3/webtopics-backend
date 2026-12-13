<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('webmentions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('post_id')->constrained()->cascadeOnDelete();

            $table->text('source');
            $table->text('target');
            $table->char('pair_hash', 64)->unique();

            $table->enum('type', ['mention', 'like', 'reply', 'repost'])->default('mention');
            $table->enum('status', ['pending', 'verified', 'rejected'])->default('pending');
            $table->string('rejection_reason')->nullable();

            $table->string('author_name')->nullable();
            $table->text('author_url')->nullable();
            $table->text('author_photo')->nullable();
            $table->text('content')->nullable();
            $table->timestamp('published_at')->nullable();

            $table->timestamp('verified_at')->nullable();
            $table->timestamps();

            $table->index(['status', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('webmentions');
    }
};
