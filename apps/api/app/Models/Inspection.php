<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\InspectionResult;
use App\Enums\InspectionType;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'tenant_id',
    'joint_id',
    'inspector_id',
    'type',
    'code',
    'inspection_date',
    'result',
    'notes',
])]
class Inspection extends DomainModel
{
    protected $table = 'inspections';

    /**
     * @return BelongsTo<Joint, $this>
     */
    public function joint(): BelongsTo
    {
        return $this->belongsTo(Joint::class);
    }

    /**
     * @return BelongsTo<Inspector, $this>
     */
    public function inspector(): BelongsTo
    {
        return $this->belongsTo(Inspector::class);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => InspectionType::class,
            'inspection_date' => 'date:Y-m-d',
            'result' => InspectionResult::class,
        ];
    }
}
