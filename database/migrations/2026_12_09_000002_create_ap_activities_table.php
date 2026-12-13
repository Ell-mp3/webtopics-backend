<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ap_activities', function (Blueprint $table) {
            $table->id();
            $table->string('type', 50);
            $table->string('activity_id', 500)->nullable();
            $table->string('actor_url', 500)->nullable()->index();
            $table->boolean('signature_valid');
            $table->string('status', 20);
            $table->text('error')->nullable();
            $table->json('payload')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ap_activities');
    }
};
