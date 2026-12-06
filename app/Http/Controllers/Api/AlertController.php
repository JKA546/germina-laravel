<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Alert;
use App\Models\Setting;
use App\Services\TelegramService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * API Controller: AlertController
 *
 * Powers the Alerts & Settings screen in the PWA: lists alert history,
 * marks alerts as acknowledged by the nursery operator, and sends test
 * Telegram notifications so farmers can verify their Bot setup.
 */
class AlertController extends Controller
{
    public function __construct(
        protected TelegramService $telegramService
    ) {}

    /**
     * Fetch alerts for the nursery ordered newest-first, along with unacknowledged count.
     *
     * Endpoint: GET /api/alerts
     *
     * @param  Request  $request
     * @return JsonResponse
     */
    public function index(Request $request): JsonResponse
    {
        $nurseryId = $request->query('nursery_id', 'la_trinidad_01');

        $alerts = Alert::with('batch')
            ->where('nursery_id', $nurseryId)
            ->orderBy('triggered_at', 'desc')
            ->limit(50)
            ->get();

        $unacknowledgedCount = Alert::where('nursery_id', $nurseryId)
            ->unacknowledged()
            ->count();

        return response()->json([
            'success' => true,
            'data'    => $alerts,
            'meta'    => [
                'unacknowledged_count' => $unacknowledgedCount,
            ],
            'message' => 'Alerts fetched successfully.',
        ]);
    }

    /**
     * Mark a specific alert as acknowledged by the nursery operator.
     *
     * Endpoint: POST /api/alerts/{id}/acknowledge
     *
     * @param  int|string  $id
     * @return JsonResponse
     */
    public function acknowledge($id): JsonResponse
    {
        $alert = Alert::find($id);

        if (!$alert) {
            return response()->json([
                'success' => false,
                'data'    => null,
                'message' => 'Alert not found.',
            ], 404);
        }

        $alert->update([
            'acknowledged'    => true,
            'acknowledged_at' => now(),
        ]);

        return response()->json([
            'success' => true,
            'data'    => $alert,
            'message' => 'Alert acknowledged.',
        ]);
    }

    /**
     * Send a test Telegram alert so the operator can verify their Bot Token & Chat ID.
     *
     * Endpoint: POST /api/test-alert
     *
     * @param  Request  $request
     * @return JsonResponse
     */
    public function test(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'message' => 'nullable|string|max:500',
        ]);

        $setting = Setting::where('nursery_id', 'la_trinidad_01')->first();

        if (!$setting || !$setting->shouldSendTelegram()) {
            return response()->json([
                'success' => false,
                'data'    => null,
                'message' => 'Telegram is disabled or missing Bot Token / Chat ID. Enable and save Telegram settings first.',
            ], 422);
        }

        $customNote = $validated['message'] ?? 'Test notification from Germina Nursery Monitor (La Trinidad 01).';
        $formattedMessage = "🌱 GERMINA TEST ALERT\n"
            . "Nursery: La Trinidad 01\n"
            . "Time: " . now()->format('M d, h:i A') . "\n"
            . "Message: {$customNote}";

        $sent = $this->telegramService->sendAlert($formattedMessage, 'test');

        // Log the test event in the alert history table for traceability
        $alert = Alert::create([
            'nursery_id'    => 'la_trinidad_01',
            'alert_type'    => 'test',
            'message'       => $customNote,
            'severity'      => 'info',
            'triggered_at'  => now(),
            'acknowledged'  => true,
            'acknowledged_at' => now(),
            'telegram_sent' => $sent,
        ]);

        return response()->json([
            'success' => $sent,
            'data'    => $alert,
            'message' => $sent
                ? 'Test alert sent to Telegram!'
                : 'Failed to send Telegram test message. Verify your Bot Token and Chat ID.',
        ], $sent ? 200 : 502);
    }
}