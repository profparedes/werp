<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\JointStatus;
use App\Enums\JointType;
use App\Enums\WeldingPosition;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'tenant_id',
    'project_id',
    'code',
    'welder_id',
    'rqs_id',
    'eps_id',
    'joint_type',
    'position',
    'consumable_id',
    'equipment_id',
    'weld_date',
    'inspection_date',
    'status',
    'notes',
])]
class Joint extends DomainModel
{
    protected $table = 'joints';

    /**
     * @return BelongsTo<Project, $this>
     */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    /**
     * @return BelongsTo<Welder, $this>
     */
    public function welder(): BelongsTo
    {
        return $this->belongsTo(Welder::class);
    }

    /**
     * @return BelongsTo<Rqs, $this>
     */
    public function rqs(): BelongsTo
    {
        return $this->belongsTo(Rqs::class);
    }

    /**
     * @return list<string>
     */
    public function auditExcludedAttributes(): array
    {
        return ['welder_id'];
    }

    /**
     * @return BelongsTo<Eps, $this>
     */
    public function eps(): BelongsTo
    {
        return $this->belongsTo(Eps::class);
    }

    /**
     * @return BelongsTo<Consumable, $this>
     */
    public function consumable(): BelongsTo
    {
        return $this->belongsTo(Consumable::class);
    }

    /**
     * @return BelongsTo<Equipment, $this>
     */
    public function equipment(): BelongsTo
    {
        return $this->belongsTo(Equipment::class);
    }

    /**
     * @return HasMany<Inspection, $this>
     */
    public function inspections(): HasMany
    {
        return $this->hasMany(Inspection::class);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'joint_type' => JointType::class,
            'position' => WeldingPosition::class,
            'weld_date' => 'date:Y-m-d',
            'inspection_date' => 'date:Y-m-d',
            'status' => JointStatus::class,
        ];
    }
}
