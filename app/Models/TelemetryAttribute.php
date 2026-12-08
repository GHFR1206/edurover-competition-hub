<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\HasUuid;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Catalog of telemetry attributes a robot can report.
 *
 * Rows are created and edited by an administrator, so no sensor name, colour
 * or challenge detail is hardcoded anywhere in PHP. A score object points at
 * one row through `score_objects.telemetry_attribute_id`.
 */
class TelemetryAttribute extends Model
{
    use Auditable, HasFactory, HasUuid;

    protected $fillable = [
        'uuid', 'sensor', 'value', 'label', 'unit', 'description',
        'is_active', 'position',
    ];

    protected $auditAttributes = [
        'sensor', 'value', 'label', 'unit', 'description', 'is_active', 'position',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'position' => 'integer',
        ];
    }

    /** Human-readable name including the discrete value, e.g. "Kuning (color)". */
    public function displayName(): string
    {
        return $this->label;
    }

    /** `color.yellow` or `encoder` — the stable key a robot reports. */
    public function key(): string
    {
        return $this->value === null ? $this->sensor : "{$this->sensor}.{$this->value}";
    }

    /** @return HasMany<ScoreObject> */
    public function scoreObjects(): HasMany
    {
        return $this->hasMany(ScoreObject::class);
    }
}
