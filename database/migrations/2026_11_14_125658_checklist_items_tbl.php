<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Migration: Create the `checklist_items` table.
 *
 * PURPOSE IN GERMINA ARCHITECTURE:
 * Stores the 9 standardized growing media preparation steps for every batch.
 *
 * STAKEHOLDER INSIGHT (OMAg La Trinidad — Sir Ricky Chiok):
 * Field interviews revealed that 20–35% seedling mortality in Benguet is not
 * solely caused by greenhouse humidity—unwashed cocopeat causes severe salt burn
 * and root tip necrosis. Enforcing a step-by-step washing, mixing, and sowing
 * checklist (including a mandatory EC check at Step 3) directly targets this root cause.
 */
return new class extends Migration
{
    /**
     * Run the migrations to create the `checklist_items` table.
     */
    public function up(): void
    {
        Schema::create('checklist_items', function (Blueprint $table) {
            $table->bigIncrements('id');

            // Links this checklist step to its parent seedling batch.
            // Cascade delete ensures removing a batch cleans up its checklist items.
            $table->foreignId('batch_id')
                  ->constrained('batches')
                  ->onDelete('cascade');

            // Sequential step index from 1 to 9
            $table->integer('step_number');

            // Actionable instruction displayed to the nursery worker
            $table->string('step_name');

            // Logical workflow grouping: 'washing' (1-3), 'mixing' (4-6), 'sowing' (7-9)
            $table->string('category');

            // Tracks whether the worker has completed this step
            $table->boolean('completed')->default(false);

            // Audit timestamp recording exactly when the step was checked off
            $table->timestamp('completed_at')->nullable();

            // Optional field observations (e.g., "Rinsed 4 times due to high initial EC")
            $table->text('notes')->nullable();

            // Electrical Conductivity reading (mS/cm) recorded specifically on Step 3.
            // Target is < 0.50 mS/cm before mixing with perlite and sowing.
            $table->decimal('ec_reading', 4, 2)->nullable();

            $table->timestamps();

            // Ensure a batch cannot have duplicate step numbers
            $table->unique(['batch_id', 'step_number']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('checklist_items');
    }
};