<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Migration: Create the `batches` table.
 *
 * PURPOSE IN GERMINA ARCHITECTURE:
 * Represents a cohort of romaine lettuce seedlings sown on the same date
 * (typically 10 to 50 trays of 200 cells each).
 *
 * BUSINESS LOGIC CONNECTION:
 * Benguet nursery operators track batches from sowing day through the
 * 4-day germination window and 18-day nursery cycle before transplanting
 * into open fields or hydroponic channels. Each batch automatically spawns
 * its own 9-step growing media preparation checklist upon creation.
 */
return new class extends Migration
{
    /**
     * Run the migrations to create the `batches` table.
     */
    public function up(): void
    {
        Schema::create('batches', function (Blueprint $table) {
            $table->bigIncrements('id');

            // Human-readable batch label used by nursery workers (e.g., "Batch #12")
            $table->string('name');

            // Cultivar grown in Benguet highland nurseries:
            // 'Green Ice' (loose-leaf romaine) or 'Salanova' (multi-leaf butter/romaine)
            $table->string('variety');

            // Number of 200-cell seedling trays planted in this batch
            $table->integer('tray_count');

            // Calendar date when seeds were placed into the prepared cocopeat trays
            $table->date('sowing_date');

            // Target date for field transplanting (auto-calculated as sowing_date + 18 days)
            $table->date('expected_transplant_date');

            // Lifecycle status: 'active' (in nursery), 'transplanted' (completed), or 'failed'
            $table->string('status')->default('active');

            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('batches');
    }
};