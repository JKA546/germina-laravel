<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Eloquent Model: ChecklistItem
 *
 * Represents one of the 9 media preparation steps attached to a seedling batch.
 * Tracks completion state, timestamps, farmer notes, and the critical Step 3
 * Electrical Conductivity (EC) reading.
 */
class ChecklistItem extends Model
{
    use HasFactory;

    /**
     * Mass-assignable columns for creating and updating checklist steps.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'batch_id',
        'step_number',
        'step_name',
        'category',
        'completed',
        'completed_at',
        'notes',
        'ec_reading',
    ];

    /**
     * Cast boolean, decimal, and timestamp fields properly for JSON responses.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'step_number'  => 'integer',
        'completed'    => 'boolean',
        'completed_at' => 'datetime',
        'ec_reading'   => 'float',
    ];

    /**
     * Relationship: Every checklist step belongs to one parent Batch.
     *
     * @return BelongsTo
     */
    public function batch(): BelongsTo
    {
        return $this->belongsTo(Batch::class);
    }

    /**
     * Query Scope: Sort checklist items sequentially from Step 1 to Step 9.
     * Usage: ChecklistItem::ordered()->get()
     *
     * @param  Builder  $query
     * @return Builder
     */
    public function scopeOrdered(Builder $query): Builder
    {
        return $query->orderBy('step_number', 'asc');
    }
}