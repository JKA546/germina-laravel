<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Batch;
use App\Models\ChecklistItem;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * API Controller: BatchController
 *
 * Manages romaine lettuce seedling batches (Green Ice & Salanova) and automatically
 * generates the 9-step growing media preparation checklist whenever a new batch starts.
 */
class BatchController extends Controller
{
    /**
     * List all seedling batches ordered from newest to oldest.
     * Each batch includes computed accessors (`progress_percentage`, `current_phase`, etc.).
     *
     * Endpoint: GET /api/batches
     *
     * @return JsonResponse
     */
    public function index(): JsonResponse
    {
        // Eager-load checklistItems so progress_percentage does not trigger extra queries
        $batches = Batch::with('checklistItems')
            ->orderBy('created_at', 'desc')
            ->get();

        return response()->json([
            'success' => true,
            'data'    => $batches,
            'message' => 'Batches retrieved successfully.',
        ]);
    }

    /**
     * Create a new seedling batch, calculate its 18-day transplant target date,
     * and auto-generate all 9 cocopeat media preparation checklist steps.
     *
     * Endpoint: POST /api/batches
     *
     * @param  Request  $request
     * @return JsonResponse
     */
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name'        => 'required|string|max:100',
            'variety'     => 'required|in:Green Ice,Salanova',
            'tray_count'  => 'required|integer|min:1|max:500',
            'sowing_date' => 'required|date',
        ]);

        // Wrap batch + 9 checklist items in a database transaction so partial data
        // is never left behind if an unexpected error occurs.
        $batch = DB::transaction(function () use ($validated) {
            $sowingDate = Carbon::parse($validated['sowing_date']);
            $expectedTransplantDate = $sowingDate->copy()->addDays(18);

            $newBatch = Batch::create([
                'name'                     => $validated['name'],
                'variety'                  => $validated['variety'],
                'tray_count'               => $validated['tray_count'],
                'sowing_date'              => $sowingDate->toDateString(),
                'expected_transplant_date' => $expectedTransplantDate->toDateString(),
                'status'                   => 'active',
            ]);

            // Auto-create the 9 standardized media preparation steps for this batch
            foreach (Batch::MEDIA_PREP_STEPS as $step) {
                ChecklistItem::create([
                    'batch_id'    => $newBatch->id,
                    'step_number' => $step['step_number'],
                    'step_name'   => $step['step_name'],
                    'category'    => $step['category'],
                    'completed'   => false,
                ]);
            }

            return $newBatch->load('checklistItems');
        });

        return response()->json([
            'success' => true,
            'data'    => $batch,
            'message' => "Batch '{$batch->name}' created with 9 media preparation steps.",
        ], 201);
    }

    /**
     * Retrieve a single seedling batch with its 9 ordered checklist items.
     *
     * Endpoint: GET /api/batches/{id}
     *
     * @param  int|string  $id
     * @return JsonResponse
     */
    public function show($id): JsonResponse
    {
        $batch = Batch::with(['checklistItems' => function ($query) {
            $query->ordered();
        }])->find($id);

        if (!$batch) {
            return response()->json([
                'success' => false,
                'data'    => null,
                'message' => 'Batch not found.',
            ], 404);
        }

        return response()->json([
            'success' => true,
            'data'    => $batch,
            'message' => 'Batch details retrieved.',
        ]);
    }
}