<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * Eloquent Model: SensorReading
 *
 * Represents a single environmental telemetry packet captured by the ESP32-C3
 * demo node inside the greenhouse. No relationships are required because sensor
 * readings are standalone time-series measurements keyed by `nursery_id`.
 */
class SensorReading extends Model
{
    use HasFactory;

    /**
     * Mass-assignable attributes allowed when creating readings via SensorController::store().
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'nursery_id',
        'node_id',
        'temperature_c',
        'humidity_pct',
        'soil_moisture_pct',
        'ec_ms_cm',
        'recorded_at',
    ];

    /**
     * Attribute type casting.
     * Casting decimal columns to `float` ensures Laravel's JSON serializer outputs
     * clean JavaScript numbers (e.g., 22.5) rather than strings ("22.5"), which
     * Chart.js and threshold comparisons expect.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'temperature_c'     => 'float',
        'humidity_pct'      => 'float',
        'soil_moisture_pct' => 'float',
        'ec_ms_cm'          => 'float',
        'recorded_at'       => 'datetime',
    ];
}