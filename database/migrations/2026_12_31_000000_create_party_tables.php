<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('media', function (Blueprint $table) {
            $table->id();
            $table->uuid()->unique();
            $table->string('type', 10);
            $table->string('original_path');
            $table->string('display_path');
            $table->string('thumb_path')->nullable();
            $table->string('guest_name', 40)->nullable();
            $table->boolean('hidden')->default(false);
            $table->timestamps();
        });

        Schema::create('songs', function (Blueprint $table) {
            $table->id();
            $table->string('apple_id', 30);
            $table->string('title');
            $table->string('artist');
            $table->string('artwork_url')->nullable();
            $table->string('guest_id', 36);
            $table->string('guest_name', 40)->nullable();
            // queued, playing, played, skipped, removed
            $table->string('status', 10)->default('queued')->index();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('songs');
        Schema::dropIfExists('media');
    }
};
