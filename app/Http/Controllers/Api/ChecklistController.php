<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Alert;
use App\Models\Batch;
use App\Models\ChecklistItem;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * API Controller: ChecklistController
 *
 * Updates individual steps in a batch's 9-step growing media preparation workflow.
 * Implements the OMAg La Trinidad quality gate on Step 3 (Cocopeat EC Test):
 * verifying runoff EC < 0.5 mS/cm before sowing prevents salt-induced seedling death.
 */
class ChecklistController extends Controller
{
    /**
     * Update a specific checklist step (1–9) for a given batch.
     *
     * Endpoint: POST /api/batches/{batchId}/checklist
     *
     * @param  Request     $request
     * @param  int|string  $batchId
     * @return JsonResponse
     */
    public function update(Request $request, $batchId): JsonResponse
    {
        $batch = Batch::find($batchId);

        if (!$batch) {
            return response()->json([
                'success' => false,
                'data'    => null,
                'message' => 'Batch not found.',
            ], 404);
        }

        // Validate payload: ec_reading is required when marking Step 3 as completed
        $validated = $request->validate([
            'step_number' => 'required|integer|min:1|max:9',
            'completed'   => 'required|boolean',
            'notes'       => 'nullable|string|max:1000',
            'ec_reading'  => [
                Rule::requiredIf(fn () => (int) $request->input('step_number') === 3 && (bool) $request->input('completed')),
                'nullable',
                'numeric',
                'min:0',
                'max:15',
            ],
        ]);

        $item = ChecklistItem::where('batch_id', $batch->id)
            ->where('step_number', $validated['step_number'])
            ->first();

        if (!$item) {
            return response()->json([
                'success' => false,
                'data'    => null,
                'message' => 'Checklist item not found for this batch.',
            ], 404);
        }

        $isCompleted = (bool) $validated['completed'];

        // Update step fields
        $item->completed    = $isCompleted;
        $item->completed_at = $isCompleted ? now() : null;

        if (array_key_exists('notes', $validated)) {
            $item->notes = $validated['notes'];
        }

        if ((int) $validated['step_number'] === 3 && array_key_exists('ec_reading', $validated)) {
            $item->ec_reading = $validated['ec_reading'];
        }

        $item->save();

        // Quality Gate Business Logic on Step 3 (EC Test of Washed Cocopeat)
        $mediaAlert = null;
        if ((int) $validated['step_number'] === 3 && $isCompleted && $item->ec_reading !== null) {
            if ($item->ec_reading < 0.5) {
                // Cocopeat is sufficiently washed (< 0.5 mS/cm) -> notify farmer Media is Ready!
                $mediaAlert = Alert::create([
                    'nursery_id'   => 'la_trinidad_01',
                    'batch_id'     => $batch->id,
                    'alert_type'   => 'media_ready',
                    'message'      => "Media Ready for Sowing: {$batch->name} ({$batch->variety}) washed cocopeat EC is {$item->ec_reading} mS/cm (target < 0.5 mS/cm). Safe from salt burn!",
                    'severity'     => 'info',
                    'triggered_at' => now(),
                    'acknowledged' => false,
                ]);
            } else {
                // EC is still too salty (>= 0.5 mS/cm) -> warn farmer to rinse again
                $mediaAlert = Alert::create([
                    'nursery_id'   => 'la_trinidad_01',
                    'batch_id'     => $batch->id,
                    'alert_type'   => 'ec_high',
                    'message'      => "Cocopeat Salt Warning: {$batch->name} runoff EC is {$item->ec_reading} mS/cm (above 0.5 mS/cm safe limit). Rinse cocopeat again before sowing.",
                    'severity'     => 'warning',
                    'triggered_at' => now(),
                    'acknowledged' => false,
                ]);
            }
        }

        // Reload parent batch so the frontend receives updated progress_percentage
        $batch->load('checklistItems');

        return response()->json([
            'success' => true,
            'data'    => [
                'item'                => $item,
                'progress_percentage' => $batch->progress_percentage,
                'alert'               => $mediaAlert,
            ],
            'message' => "Step {$item->step_number} updated.",
        ]);
    }
}