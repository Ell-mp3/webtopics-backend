<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sent_webmentions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('post_id')->constrained()->cascadeOnDelete();

            $table->text('target');
            $table->char('target_hash', 64);
            $table->text('endpoint')->nullable();

            $table->enum('status', ['pending', 'sent', 'no_endpoint', 'failed'])->default('pending');
            $table->unsignedSmallInteger('http_status')->nullable();
            $table->text('response')->nullable();

            $table->timestamp('sent_at')->nullable();
            $table->timestamps();

            $table->unique(['post_id', 'target_hash']);
            $table->index(['status', 'sent_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sent_webmentions');
    }
};
