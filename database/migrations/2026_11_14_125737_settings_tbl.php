<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Migration: Create the `settings` table.
 *
 * PURPOSE IN GERMINA ARCHITECTURE:
 * Persists nursery-specific alert thresholds and Telegram Bot credentials in SQLite
 * so operators can tune their warning limits directly from the mobile PWA without
 * editing server `.env` files.
 */
return new class extends Migration
{
    /**
     * Run the migrations to create the `settings` table.
     */
    public function up(): void
    {
        Schema::create('settings', function (Blueprint $table) {
            $table->bigIncrements('id');

            // Unique identifier per nursery ('la_trinidad_01' for single-nursery MVP)
            $table->string('nursery_id')->unique();

            // Telegram Bot API token obtained from @BotFather (e.g., "123456:ABC-DEF...")
            $table->string('telegram_bot_token')->nullable();

            // Destination Telegram chat/group ID where alerts are delivered
            $table->string('telegram_chat_id')->nullable();

            // Master switch allowing farmers to mute/unmute Telegram notifications
            $table->boolean('telegram_enabled')->default(false);

            // Alert if relative humidity rises above this % (default 85.00% for Benguet)
            $table->decimal('humidity_threshold_max', 5, 2)->default(85.00);

            // Alert if greenhouse temperature exceeds this °C (default 27.00°C for lettuce)
            $table->decimal('temperature_threshold_max', 5, 2)->default(27.00);

            // Alert if tray moisture drops below this % (default 35.00%)
            $table->decimal('soil_moisture_threshold_min', 5, 2)->default(35.00);

            // Alert if cocopeat runoff EC exceeds this mS/cm (default 1.50 mS/cm sensor limit)
            $table->decimal('ec_threshold_max', 4, 2)->default(1.50);

            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('settings');
    }
};