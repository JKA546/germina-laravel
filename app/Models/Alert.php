<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Eloquent Model: Alert
 *
 * Represents an actionable nursery warning, critical threshold breach,
 * or media readiness notification shown in the Alerts tab and pushed via Telegram.
 */
class Alert extends Model
{
    use HasFactory;

    /**
     * Mass-assignable attributes for alert creation and acknowledgment.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'nursery_id',
        'batch_id',
        'alert_type',
        'message',
        'severity',
        'triggered_at',
        'acknowledged',
        'acknowledged_at',
        'telegram_sent',
    ];

    /**
     * Cast timestamps and boolean flags for consistent API output.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'triggered_at'    => 'datetime',
        'acknowledged'    => 'boolean',
        'acknowledged_at' => 'datetime',
        'telegram_sent'   => 'boolean',
    ];

    /**
     * Relationship: Nullable link to a Batch (populated for batch-specific alerts
     * such as Step 3 cocopeat EC readiness; null for greenhouse sensor alerts).
     *
     * @return BelongsTo
     */
    public function batch(): BelongsTo
    {
        return $this->belongsTo(Batch::class);
    }

    /**
     * Query Scope: Filter only alerts that the farmer has not yet acknowledged.
     * Usage: Alert::unacknowledged()->count()
     *
     * @param  Builder  $query
     * @return Builder
     */
    public function scopeUnacknowledged(Builder $query): Builder
    {
        return $query->where('acknowledged', false);
    }

    /**
     * Query Scope: Filter alerts triggered within the last 7 days.
     * Usage: Alert::recent()->get()
     *
     * @param  Builder  $query
     * @return Builder
     */
    public function scopeRecent(Builder $query): Builder
    {
        return $query->where('triggered_at', '>=', now()->subDays(7));
    }
}