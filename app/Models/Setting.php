<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * Eloquent Model: Setting
 *
 * Stores threshold rules and Telegram Bot credentials for the nursery.
 * Standalone configuration model (no foreign key relationships needed).
 */
class Setting extends Model
{
    use HasFactory;

    /**
     * Mass-assignable configuration fields.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'nursery_id',
        'telegram_bot_token',
        'telegram_chat_id',
        'telegram_enabled',
        'humidity_threshold_max',
        'temperature_threshold_max',
        'soil_moisture_threshold_min',
        'ec_threshold_max',
    ];

    /**
     * Cast boolean switch and numeric threshold values properly.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'telegram_enabled'            => 'boolean',
        'humidity_threshold_max'      => 'float',
        'temperature_threshold_max'   => 'float',
        'soil_moisture_threshold_min' => 'float',
        'ec_threshold_max'            => 'float',
    ];

    /**
     * Determine whether Telegram alerts can and should be dispatched.
     * Prevents unnecessary outbound HTTP requests when Telegram is toggled off
     * or when either the Bot Token or Chat ID is missing.
     *
     * @return bool
     */
    public function shouldSendTelegram(): bool
    {
        return (bool) $this->telegram_enabled
            && !empty(trim((string) $this->telegram_bot_token))
            && !empty(trim((string) $this->telegram_chat_id));
    }

    /**
     * Return a masked version of the Telegram Bot Token (e.g., "1234***5678")
     * so secret credentials are never leaked in GET /api/settings responses.
     *
     * @return string|null
     */
    public function getMaskedBotToken(): ?string
    {
        $token = (string) $this->telegram_bot_token;
        if ($token === '') {
            return null;
        }

        if (strlen($token) <= 8) {
            return '****';
        }

        return substr($token, 0, 4) . '***' . substr($token, -4);
    }
}