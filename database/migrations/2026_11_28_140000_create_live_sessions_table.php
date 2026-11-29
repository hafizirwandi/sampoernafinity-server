<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // TikTok LIVE sessions recorded by the desktop app and synced here so
        // the web member area can show the same analytics.
        Schema::create('live_sessions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            // The desktop app's own session id (stable across re-syncs).
            $table->string('client_id', 64);
            $table->string('username', 100)->nullable();
            $table->dateTime('started_at');
            $table->dateTime('ended_at')->nullable();
            $table->unsignedBigInteger('diamonds')->default(0);
            $table->unsignedInteger('new_followers')->default(0);
            $table->unsignedInteger('new_subscribers')->default(0);
            $table->unsignedInteger('shares')->default(0);
            $table->json('gifters')->nullable();
            $table->json('gifts')->nullable();
            $table->json('sharers')->nullable();
            $table->json('followers')->nullable();
            $table->timestamps();

            $table->unique(['user_id', 'client_id']);
            $table->index(['user_id', 'started_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('live_sessions');
    }
};
