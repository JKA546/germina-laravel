<?php

namespace App\Services;

use App\Models\Alert;
use App\Models\Setting;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Service Class: TelegramService
 *
 * WHY THIS SERVICE CLASS EXISTS:
 * Following clean Laravel architecture, external third-party API integrations
 * belong in dedicated Service classes rather than inside Controllers. This keeps
 * `SensorController` and `AlertController` focused on HTTP request/response handling,
 * makes Telegram messaging reusable across controllers, and simplifies testing.
 *
 * HOW TELEGRAM BOT API WORKS:
 * Telegram exposes a simple REST endpoint:
 *   POST https://api.telegram.org/bot<BOT_TOKEN>/sendMessage
 * Sending JSON `{ "chat_id": "<CHAT_ID>", "text": "<MESSAGE>" }` delivers an
 * instant push notification to the farmer's Telegram app on any smartphone.
 *
 * WHY WE CATCH EXCEPTIONS INSTEAD OF THROWING:
 * Highland nurseries in Benguet frequently experience intermittent cellular/Wi-Fi
 * connectivity. If Telegram's servers are unreachable, we log the error and return
 * `false` so the ESP32 sensor reading and local SQLite alert still save cleanly.
 */
class TelegramService
{
    /**
     * Send a formatted alert message via the Telegram Bot API.
     *
     * @param  string  $message  Human-readable alert body to send
     * @param  string  $type     Alert type key (e.g., 'humidity_high', 'test')
     * @return bool              True if Telegram accepted the message, false otherwise
     */
    public function sendAlert(string $message, string $type = 'info'): bool
    {
        // Load the active nursery settings to retrieve the Bot Token and Chat ID
        $setting = Setting::where('nursery_id', 'la_trinidad_01')->first();

        // Fallback to .env values if database fields are empty
        $botToken = $setting?->telegram_bot_token ?: config('services.telegram.bot_token', env('TELEGRAM_BOT_TOKEN'));
        $chatId   = $setting?->telegram_chat_id ?: config('services.telegram.chat_id', env('TELEGRAM_CHAT_ID'));

        if (empty($botToken) || empty($chatId)) {
            Log::warning("TelegramService: Skipped sending '{$type}' alert because bot_token or chat_id is missing.");
            return false;
        }

        $endpoint = "https://api.telegram.org/bot{$botToken}/sendMessage";

        try {
            // Use Laravel's built-in Guzzle-backed HTTP client with a 10-second timeout
            $response = Http::timeout(10)->post($endpoint, [
                'chat_id' => $chatId,
                'text'    => $message,
            ]);

            if ($response->successful() && ($response->json('ok') === true)) {
                return true;
            }

            Log::error('TelegramService: Telegram API returned an error response.', [
                'type'   => $type,
                'status' => $response->status(),
                'body'   => $response->body(),
            ]);

            return false;
        } catch (Throwable $e) {
            // Catch network timeouts, DNS errors, or SSL issues without crashing the API request
            Log::error('TelegramService: Exception while contacting Telegram API.', [
                'type'  => $type,
                'error' => $e->getMessage(),
            ]);

            return false;
        }
    }

    /**
     * Convert an Alert Eloquent model into a structured, farmer-friendly Telegram message
     * tailored to Benguet greenhouse operations.
     *
     * @param  Alert       $alert      The newly created Alert model
     * @param  string|null $valueStr   Optional measured sensor value (e.g., "89%")
     * @param  string|null $threshStr  Optional configured threshold (e.g., "85%")
     * @return string
     */
    public function formatMessage(Alert $alert, ?string $valueStr = null, ?string $threshStr = null): string
    {
        // Map internal alert_type codes to clear human titles and practical greenhouse actions
        $meta = match ($alert->alert_type) {
            'humidity_high' => [
                'label'  => 'Humidity Warning',
                'action' => 'Open side vents and roll up plastic curtains to reduce humidity and prevent fungal damping-off.',
            ],
            'temperature_high' => [
                'label'  => 'High Temperature Warning',
                'action' => 'Deploy shade net (50%) and increase ridge ventilation to protect romaine seedlings from heat stress.',
            ],
            'soil_moisture_low' => [
                'label'  => 'Low Tray Moisture Warning',
                'action' => 'Mist 200-cell trays lightly with clean water so cocopeat plugs do not dry out.',
            ],
            'ec_high' => [
                'label'  => 'Cocopeat Salt (EC) Warning',
                'action' => 'Do NOT sow yet. Rinse cocopeat again with fresh water until runoff EC is below 0.5 mS/cm.',
            ],
            'media_ready' => [
                'label'  => 'Media Ready for Sowing',
                'action' => 'Cocopeat EC is safe (< 0.5 mS/cm). Proceed to mix with perlite (3:1) and sow seeds.',
            ],
            default => [
                'label'  => 'Nursery Notification',
                'action' => 'Check the Germina dashboard for full nursery details.',
            ],
        };

        $nurseryName = ucwords(str_replace('_', ' ', $alert->nursery_id ?? 'la_trinidad_01'));
        $timeFormatted = ($alert->triggered_at ?? now())->format('M d, h:i A');

        $lines = [
            '🌱 GERMINA ALERT',
            "Type: {$meta['label']}",
        ];

        if ($valueStr !== null) {
            $lines[] = "Value: {$valueStr}";
        }
        if ($threshStr !== null) {
            $lines[] = "Threshold: {$threshStr}";
        }

        $lines[] = "Nursery: {$nurseryName}";
        $lines[] = "Time: {$timeFormatted}";
        $lines[] = "Action: {$meta['action']}";

        return implode("\n", $lines);
    }
}