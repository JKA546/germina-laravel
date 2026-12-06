<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Eloquent Model: Batch
 *
 * Represents a batch of Green Ice or Salanova romaine lettuce seedlings.
 * Encapsulates nursery timeline calculations (days since sowing, days until
 * transplant, growth phase) and media preparation completion percentages so
 * the frontend PWA remains a thin presentation layer.
 */
class Batch extends Model
{
    use HasFactory;

    /**
     * Mass-assignable fields when creating or updating a seedling batch.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'name',
        'variety',
        'tray_count',
        'sowing_date',
        'expected_transplant_date',
        'status',
    ];

    /**
     * Cast dates to Carbon instances and tray_count to integer.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'tray_count'               => 'integer',
        'sowing_date'              => 'date:Y-m-d',
        'expected_transplant_date' => 'date:Y-m-d',
    ];

    /**
     * Automatically include these computed accessors whenever a Batch model
     * is converted to JSON for API responses.
     *
     * @var array<int, string>
     */
    protected $appends = [
        'days_since_sowing',
        'days_until_transplant',
        'progress_percentage',
        'current_phase',
    ];

    /**
     * Standard 9-step growing media preparation workflow validated with
     * Sir Ricky Chiok (OMAg, La Trinidad). Shared by BatchController and DatabaseSeeder.
     *
     * @var array<int, array{step_number: int, category: string, step_name: string}>
     */
    public const MEDIA_PREP_STEPS = [
        ['step_number' => 1, 'category' => 'washing', 'step_name' => 'Soak cocopeat blocks in water (30 min)'],
        ['step_number' => 2, 'category' => 'washing', 'step_name' => 'Drain and rinse 3x until runoff clears'],
        ['step_number' => 3, 'category' => 'washing', 'step_name' => 'Test EC of washed cocopeat (target < 0.5 mS/cm)'],
        ['step_number' => 4, 'category' => 'mixing',  'step_name' => 'Mix cocopeat + perlite (3:1 ratio)'],
        ['step_number' => 5, 'category' => 'mixing',  'step_name' => 'Fill 200-cell trays evenly'],
        ['step_number' => 6, 'category' => 'mixing',  'step_name' => 'Lightly compact media in cells'],
        ['step_number' => 7, 'category' => 'sowing',  'step_name' => 'Place 1 pelletized seed per cell'],
        ['step_number' => 8, 'category' => 'sowing',  'step_name' => 'Cover trays with clear plastic dome'],
        ['step_number' => 9, 'category' => 'sowing',  'step_name' => 'Move to germination bench'],
    ];

    /**
     * Relationship: A batch has 9 ordered growing media preparation checklist items.
     *
     * @return HasMany
     */
    public function checklistItems(): HasMany
    {
        return $this->hasMany(ChecklistItem::class)->orderBy('step_number', 'asc');
    }

    /**
     * Accessor: Calculate whole days elapsed since the sowing date.
     * Clamped at 0 if a batch was scheduled for a future sowing date.
     *
     * @return int
     */
    public function getDaysSinceSowingAttribute(): int
    {
        if (!$this->sowing_date) {
            return 0;
        }

        $days = Carbon::parse($this->sowing_date)->startOfDay()->diffInDays(now()->startOfDay(), false);

        return max(0, (int) $days);
    }

    /**
     * Accessor: Calculate remaining days until expected field transplanting
     * (sowing_date + 18 days). Returns 0 once the target date is reached.
     *
     * @return int
     */
    public function getDaysUntilTransplantAttribute(): int
    {
        if (!$this->expected_transplant_date) {
            return 0;
        }

        $days = now()->startOfDay()->diffInDays(Carbon::parse($this->expected_transplant_date)->startOfDay(), false);

        return max(0, (int) $days);
    }

    /**
     * Accessor: Calculate checklist completion percentage (0 to 100).
     * Uses loaded relation if available to avoid N+1 SQL queries on batch lists.
     *
     * @return int
     */
    public function getProgressPercentageAttribute(): int
    {
        $items = $this->relationLoaded('checklistItems')
            ? $this->checklistItems
            : $this->checklistItems()->get();

        $total = $items->count();
        if ($total === 0) {
            return 0;
        }

        $completedCount = $items->where('completed', true)->count();

        return (int) round(($completedCount / $total) * 100);
    }

    /**
     * Accessor: Determine the biological growth stage of the lettuce batch.
     * Days 1–4 require high moisture under germination domes; Days 5–21 require
     * higher airflow and light once true leaves emerge.
     *
     * @return string
     */
    public function getCurrentPhaseAttribute(): string
    {
        return $this->days_since_sowing <= 4
            ? 'Germination Phase (Days 1-4)'
            : 'True Leaf Stage (Days 5-21)';
    }
}