<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('overlay_templates', function (Blueprint $table) {
            $table->id();
            // Which overlay widget the style belongs to, e.g. "goal-like".
            $table->string('widget', 50);
            // Stable style id the desktop overlay page renders, e.g. "like-01".
            $table->string('key', 50);
            $table->string('name');
            $table->string('description')->nullable();
            // Free styles work for everyone; the rest need the "goal-overlay-pro" feature.
            $table->boolean('is_free')->default(false);
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();

            $table->unique(['widget', 'key']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('overlay_templates');
    }
};
