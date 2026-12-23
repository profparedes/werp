<?php

declare(strict_types=1);

namespace App\Support\Files;

use App\Models\Company;
use App\Models\Consumable;
use App\Models\Eps;
use App\Models\Equipment;
use App\Models\Ieis;
use App\Models\Inspection;
use App\Models\Inspector;
use App\Models\Joint;
use App\Models\Project;
use App\Models\Rqps;
use App\Models\Rqs;
use App\Models\Welder;
use App\Support\Catalog\ModuleCatalog;
use Illuminate\Database\Eloquent\Model;

/**
 * Mapa oficial de tipos de entidade aceitos em `file_links` (os 12 módulos do
 * catálogo) para os models Eloquent correspondentes.
 *
 * As consultas usam os models de domínio, portanto respeitam automaticamente
 * `TenantContext`/`BelongsToTenant` e `SoftDeletes` (entidade de outro tenant
 * ou soft-deleted não é encontrada).
 */
final class FileLinkEntityResolver
{
    /**
     * @var array<string, class-string<Model>>
     */
    private const MODULE_MODELS = [
        'companies' => Company::class,
        'projects' => Project::class,
        'welders' => Welder::class,
        'rqs' => Rqs::class,
        'inspectors' => Inspector::class,
        'equipments' => Equipment::class,
        'consumables' => Consumable::class,
        'rqps' => Rqps::class,
        'eps' => Eps::class,
        'ieis' => Ieis::class,
        'joints' => Joint::class,
        'inspections' => Inspection::class,
    ];

    public function __construct(private readonly ModuleCatalog $catalog) {}

    /**
     * @return list<string>
     */
    public function supportedTypes(): array
    {
        return array_keys(self::MODULE_MODELS);
    }

    public function isSupported(string $entityType): bool
    {
        return isset(self::MODULE_MODELS[$entityType]);
    }

    /**
     * @return class-string<Model>|null
     */
    public function modelClass(string $entityType): ?string
    {
        return self::MODULE_MODELS[$entityType] ?? null;
    }

    /**
     * Busca a entidade no módulo informado respeitando tenant e soft delete.
     */
    public function find(string $entityType, string $entityId): ?Model
    {
        $modelClass = $this->modelClass($entityType);

        if ($modelClass === null) {
            return null;
        }

        return $modelClass::query()->whereKey($entityId)->first();
    }

    public function moduleLabel(string $entityType): ?string
    {
        return $this->catalog->exists($entityType)
            ? $this->catalog->get($entityType)->label
            : null;
    }

    public function moduleSingularLabel(string $entityType): ?string
    {
        return $this->catalog->exists($entityType)
            ? $this->catalog->get($entityType)->singularLabel
            : null;
    }

    public function entityLabel(string $entityType, string $entityId): ?string
    {
        $entity = $this->find($entityType, $entityId);

        if ($entity === null) {
            return null;
        }

        return $this->labelFor($entityType, $entity);
    }

    private function labelFor(string $entityType, Model $entity): string
    {
        return match ($entityType) {
            'companies' => (string) $entity->getAttribute('name'),
            'projects' => $this->joinCodeAndName($entity, 'name'),
            'welders' => (string) $entity->getAttribute('name'),
            'rqs' => (string) $entity->getAttribute('code'),
            'inspectors' => (string) $entity->getAttribute('name'),
            'equipments' => (string) $entity->getAttribute('name'),
            'consumables' => (string) $entity->getAttribute('name'),
            'rqps' => $this->joinCodeAndName($entity, 'title'),
            'eps' => (string) $entity->getAttribute('code'),
            'ieis' => (string) $entity->getAttribute('code'),
            'joints' => (string) $entity->getAttribute('code'),
            'inspections' => (string) $entity->getAttribute('code'),
            default => (string) $entity->getKey(),
        };
    }

    private function joinCodeAndName(Model $entity, string $nameAttribute): string
    {
        $code = trim((string) $entity->getAttribute('code'));
        $name = trim((string) $entity->getAttribute($nameAttribute));

        if ($code === '') {
            return $name;
        }

        if ($name === '') {
            return $code;
        }

        return $code.' — '.$name;
    }
}
