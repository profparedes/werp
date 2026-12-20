<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\CompanyType;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'tenant_id',
    'type',
    'name',
    'document',
    'contact_name',
    'email',
    'phone',
    'address',
    'notes',
])]
class Company extends DomainModel
{
    /**
     * @return HasMany<Project, $this>
     */
    public function projects(): HasMany
    {
        return $this->hasMany(Project::class);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => CompanyType::class,
        ];
    }
}
