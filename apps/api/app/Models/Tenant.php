<?php

declare(strict_types=1);

namespace App\Models;

use Database\Factories\TenantFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['name', 'cnpj', 'plan', 'storage_limit_bytes', 'storage_used_bytes'])]
class Tenant extends Model
{
    /** @use HasFactory<TenantFactory> */
    use HasFactory, HasUuids;

    public $incrementing = false;

    protected $keyType = 'string';

    /**
     * @return HasMany<User, $this>
     */
    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    /**
     * @return HasMany<TenantModuleSetting, $this>
     */
    public function moduleSettings(): HasMany
    {
        return $this->hasMany(TenantModuleSetting::class);
    }

    /**
     * @return HasMany<AuditLog, $this>
     */
    public function auditLogs(): HasMany
    {
        return $this->hasMany(AuditLog::class);
    }

    /**
     * @return HasMany<Company, $this>
     */
    public function companies(): HasMany
    {
        return $this->hasMany(Company::class);
    }

    /**
     * @return HasMany<Project, $this>
     */
    public function projects(): HasMany
    {
        return $this->hasMany(Project::class);
    }

    /**
     * @return HasMany<Welder, $this>
     */
    public function welders(): HasMany
    {
        return $this->hasMany(Welder::class);
    }

    /**
     * @return HasMany<Operational, $this>
     */
    public function operational(): HasMany
    {
        return $this->hasMany(Operational::class);
    }

    /**
     * @return HasMany<Inspector, $this>
     */
    public function inspectors(): HasMany
    {
        return $this->hasMany(Inspector::class);
    }

    /**
     * @return HasMany<Equipment, $this>
     */
    public function equipments(): HasMany
    {
        return $this->hasMany(Equipment::class);
    }

    /**
     * @return HasMany<Consumable, $this>
     */
    public function consumables(): HasMany
    {
        return $this->hasMany(Consumable::class);
    }

    /**
     * @return HasMany<Rqs, $this>
     */
    public function rqs(): HasMany
    {
        return $this->hasMany(Rqs::class);
    }

    /**
     * @return HasMany<Rqps, $this>
     */
    public function rqps(): HasMany
    {
        return $this->hasMany(Rqps::class);
    }

    /**
     * @return HasMany<Eps, $this>
     */
    public function eps(): HasMany
    {
        return $this->hasMany(Eps::class);
    }

    /**
     * @return HasMany<Ieis, $this>
     */
    public function ieis(): HasMany
    {
        return $this->hasMany(Ieis::class);
    }

    /**
     * @return HasMany<Joint, $this>
     */
    public function joints(): HasMany
    {
        return $this->hasMany(Joint::class);
    }

    /**
     * @return HasMany<Inspection, $this>
     */
    public function inspections(): HasMany
    {
        return $this->hasMany(Inspection::class);
    }

    /**
     * @return HasMany<Folder, $this>
     */
    public function folders(): HasMany
    {
        return $this->hasMany(Folder::class);
    }

    /**
     * @return HasMany<StoredFile, $this>
     */
    public function files(): HasMany
    {
        return $this->hasMany(StoredFile::class);
    }

    /**
     * @return HasMany<FileLink, $this>
     */
    public function fileLinks(): HasMany
    {
        return $this->hasMany(FileLink::class);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'storage_limit_bytes' => 'integer',
            'storage_used_bytes' => 'integer',
        ];
    }
}
