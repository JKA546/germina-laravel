<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Setting;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * API Controller: SettingController
 *
 * Manages greenhouse threshold rules and Telegram Bot credentials for the nursery.
 * Masks the Telegram Bot Token on read responses so sensitive API keys are not
 * exposed in plain text over the network.
 */
class SettingController extends Controller
{
    /**
     * Return the current nursery settings with the Telegram Bot Token masked.
     *
     * Endpoint: GET /api/settings
     *
     * @return JsonResponse
     */
    public function index(): JsonResponse
    {
        $setting = Setting::firstOrCreate(
            ['nursery_id' => 'la_trinidad_01'],
            [
                'telegram_enabled'            => false,
                'humidity_threshold_max'      => 85.00,
                'temperature_threshold_max'   => 27.00,
                'soil_moisture_threshold_min' => 35.00,
                'ec_threshold_max'            => 1.50,
            ]
        );

        return response()->json([
            'success' => true,
            'data'    => $this->formatSettingsResponse($setting),
            'message' => 'Settings retrieved.',
        ]);
    }

    /**
     * Save Telegram Bot Token, Chat ID, and enabled toggle.
     *
     * Endpoint: POST /api/settings/telegram
     *
     * @param  Request  $request
     * @return JsonResponse
     */
    public function updateTelegram(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'bot_token' => 'nullable|string|max:255',
            'chat_id'   => 'nullable|string|max:100',
            'enabled'   => 'required|boolean',
        ]);

        $setting = Setting::firstOrCreate(['nursery_id' => 'la_trinidad_01']);

        // Only overwrite the stored token if the user entered a new non-masked value
        $incomingToken = trim((string) ($validated['bot_token'] ?? ''));
        if ($incomingToken !== '' && !str_contains($incomingToken, '***')) {
            $setting->telegram_bot_token = $incomingToken;
        }

        if (array_key_exists('chat_id', $validated)) {
            $setting->telegram_chat_id = trim((string) $validated['chat_id']) ?: null;
        }

        $setting->telegram_enabled = (bool) $validated['enabled'];
        $setting->save();

        return response()->json([
            'success' => true,
            'data'    => $this->formatSettingsResponse($setting),
            'message' => 'Telegram settings updated.',
        ]);
    }

    /**
     * Save custom greenhouse microclimate alert thresholds.
     *
     * Endpoint: POST /api/settings/thresholds
     *
     * @param  Request  $request
     * @return JsonResponse
     */
    public function updateThresholds(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'humidity_threshold_max'      => 'required|numeric|min:40|max:100',
            'temperature_threshold_max'   => 'required|numeric|min:10|max:45',
            'soil_moisture_threshold_min' => 'required|numeric|min:5|max:90',
            'ec_threshold_max'            => 'nullable|numeric|min:0.2|max:5.0',
        ]);

        $setting = Setting::firstOrCreate(['nursery_id' => 'la_trinidad_01']);

        $setting->humidity_threshold_max      = $validated['humidity_threshold_max'];
        $setting->temperature_threshold_max   = $validated['temperature_threshold_max'];
        $setting->soil_moisture_threshold_min = $validated['soil_moisture_threshold_min'];

        if (isset($validated['ec_threshold_max'])) {
            $setting->ec_threshold_max = $validated['ec_threshold_max'];
        }

        $setting->save();

        return response()->json([
            'success' => true,
            'data'    => $this->formatSettingsResponse($setting),
            'message' => 'Microclimate alert thresholds saved.',
        ]);
    }

    /**
     * Build a safe JSON payload that masks the raw Telegram Bot Token.
     *
     * @param  Setting  $setting
     * @return array<string, mixed>
     */
    protected function formatSettingsResponse(Setting $setting): array
    {
        return [
            'id'                          => $setting->id,
            'nursery_id'                  => $setting->nursery_id,
            'telegram_bot_token'          => $setting->getMaskedBotToken(),
            'has_bot_token'               => !empty($setting->telegram_bot_token),
            'telegram_chat_id'            => $setting->telegram_chat_id,
            'telegram_enabled'            => $setting->telegram_enabled,
            'humidity_threshold_max'      => $setting->humidity_threshold_max,
            'temperature_threshold_max'   => $setting->temperature_threshold_max,
            'soil_moisture_threshold_min' => $setting->soil_moisture_threshold_min,
            'ec_threshold_max'            => $setting->ec_threshold_max,
        ];
    }
}