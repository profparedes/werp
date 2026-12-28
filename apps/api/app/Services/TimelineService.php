<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\ProjectStatus;
use App\Models\Consumable;
use App\Models\Equipment;
use App\Models\Inspector;
use App\Models\Project;
use App\Models\Rqps;
use App\Models\Rqs;
use App\Models\TenantModuleSetting;
use App\Support\Catalog\ModuleCatalog;
use App\Support\Catalog\ModuleColumnOption;
use App\Support\Catalog\ModuleDefinition;
use BackedEnum;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * Read-only, per-tenant Timeline aggregating deadlines from existing records.
 *
 * No persistence is created: deadlines are derived from the six date-bearing
 * source modules. All queries explicitly filter by `tenant_id`, exclude
 * soft-deleted rows, ignore disabled modules, and classify deadlines using
 * `Carbon::today()` in UTC with an inclusive configurable upcoming window.
 */
final class TimelineService
{
    public const DEFAULT_WINDOW_DAYS = 90;

    public const BUCKET_OVERDUE = 'overdue';

    public const BUCKET_TODAY = 'today';

    public const BUCKET_UPCOMING = 'upcoming';

    /**
     * Source modules in the official catalog order.
     *
     * @var list<string>
     */
    public const SOURCE_MODULES = [
        'projects',
        'rqs',
        'inspectors',
        'equipments',
        'consumables',
        'rqps',
    ];

    /**
     * @var list<string>
     */
    public const BUCKETS = [
        self::BUCKET_OVERDUE,
        self::BUCKET_TODAY,
        self::BUCKET_UPCOMING,
    ];

    public function __construct(
        private readonly TenantContext $tenantContext,
        private readonly ModuleCatalog $catalog,
    ) {}

    public function windowDays(): int
    {
        $configured = config('timeline.window_days', self::DEFAULT_WINDOW_DAYS);

        if (is_string($configured)) {
            $configured = trim($configured);
        }

        if (is_bool($configured) || $configured === '') {
            return self::DEFAULT_WINDOW_DAYS;
        }

        $validated = filter_var($configured, FILTER_VALIDATE_INT);

        if ($validated === false || $validated < 0) {
            return self::DEFAULT_WINDOW_DAYS;
        }

        return $validated;
    }

    /**
     * @return array<string, mixed>
     */
    public function timeline(?string $module = null, ?string $bucket = null): array
    {
        $tenantId = $this->tenantId();
        $today = Carbon::today();
        $todayDate = $today->toDateString();
        $windowDays = $this->windowDays();
        $windowEndDate = $today->copy()->addDays($windowDays)->toDateString();
        $enabledModules = $this->enabledSourceModules($tenantId);

        $items = [];

        foreach ($enabledModules as $moduleKey) {
            foreach ($this->sourceItems($moduleKey, $tenantId, $today, $todayDate, $windowEndDate) as $item) {
                $items[] = $item;
            }
        }

        usort($items, $this->compareItems(...));

        $summary = $this->summaryFor($items, $enabledModules);

        $filteredItems = array_values(array_filter(
            $items,
            static function (array $item) use ($module, $bucket): bool {
                if ($module !== null && $item['module_key'] !== $module) {
                    return false;
                }

                if ($bucket !== null && $item['bucket'] !== $bucket) {
                    return false;
                }

                return true;
            },
        ));

        return [
            'generated_at' => Carbon::now()->toIso8601String(),
            'today' => $todayDate,
            'window_days' => $windowDays,
            'filters' => [
                'module' => $module,
                'bucket' => $bucket,
            ],
            'summary' => $summary,
            'items' => $filteredItems,
        ];
    }

    private function tenantId(): string
    {
        $tenantId = $this->tenantContext->id();

        if ($tenantId === null) {
            throw new LogicException('TenantContext não definido para a Timeline.');
        }

        return $tenantId;
    }

    /**
     * @return list<string>
     */
    private function enabledSourceModules(string $tenantId): array
    {
        $disabled = TenantModuleSetting::query()
            ->where('tenant_id', $tenantId)
            ->whereIn('module_key', self::SOURCE_MODULES)
            ->where('is_enabled', false)
            ->pluck('module_key')
            ->all();

        return array_values(array_filter(
            self::SOURCE_MODULES,
            static fn (string $module): bool => ! in_array($module, $disabled, true),
        ));
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function sourceItems(
        string $moduleKey,
        string $tenantId,
        Carbon $today,
        string $todayDate,
        string $windowEndDate,
    ): array {
        [$modelClass, $dateField, $statuses] = $this->sourceConfig($moduleKey);

        $query = $modelClass::query()
            ->where('tenant_id', $tenantId)
            ->whereNotNull($dateField)
            ->whereDate($dateField, '<=', $windowEndDate);

        if ($statuses !== null) {
            $query->whereIn('status', $statuses);
        }

        $definition = $this->catalog->get($moduleKey);

        return $query->get()
            ->map(fn (Model $record): array => $this->itemFor(
                $moduleKey,
                $definition,
                $dateField,
                $record,
                $todayDate,
                $today,
            ))
            ->all();
    }

    /**
     * @return array{
     *     0: class-string<Model>,
     *     1: string,
     *     2: list<string>|null
     * }
     */
    private function sourceConfig(string $moduleKey): array
    {
        return match ($moduleKey) {
            'projects' => [
                Project::class,
                'end_date',
                [
                    ProjectStatus::Planned->value,
                    ProjectStatus::InProgress->value,
                    ProjectStatus::OnHold->value,
                ],
            ],
            'rqs' => [Rqs::class, 'expiration_date', null],
            'inspectors' => [Inspector::class, 'expiration_date', null],
            'equipments' => [Equipment::class, 'calibration_expiration_date', null],
            'consumables' => [Consumable::class, 'expiration_date', null],
            'rqps' => [Rqps::class, 'expiration_date', null],
        };
    }

    /**
     * @return array<string, mixed>
     */
    private function itemFor(
        string $moduleKey,
        ModuleDefinition $definition,
        string $dateField,
        Model $record,
        string $todayDate,
        Carbon $today,
    ): array {
        $date = $this->dateString($record->getAttribute($dateField));

        return [
            'id' => (string) $record->getKey(),
            'module_key' => $moduleKey,
            'module_label' => $definition->label,
            'title' => $this->titleFor($moduleKey, $record),
            'subtitle' => $this->subtitleFor($moduleKey, $record),
            'date' => $date,
            'date_field' => $dateField,
            'date_label' => $definition->column($dateField)?->label ?? $dateField,
            'days_remaining' => $this->daysRemaining($date, $today),
            'bucket' => $this->bucketFor($date, $todayDate),
            'status' => $this->enumValue($record->getAttribute('status')),
        ];
    }

    private function titleFor(string $moduleKey, Model $record): string
    {
        return match ($moduleKey) {
            'projects' => (string) $record->getAttribute('code'),
            'rqs' => (string) $record->getAttribute('code'),
            'rqps' => (string) $record->getAttribute('code'),
            'inspectors' => (string) $record->getAttribute('name'),
            'equipments' => (string) $record->getAttribute('name'),
            'consumables' => (string) $record->getAttribute('name'),
        };
    }

    private function subtitleFor(string $moduleKey, Model $record): ?string
    {
        return match ($moduleKey) {
            'projects' => $this->nonEmptyString($record->getAttribute('name')),
            'rqs' => $this->rqsSubtitle($record),
            'rqps' => $this->nonEmptyString($record->getAttribute('title')),
            'inspectors' => $this->inspectorSubtitle($record),
            'equipments' => $this->nonEmptyString($record->getAttribute('serial_number')),
            'consumables' => $this->nonEmptyString($record->getAttribute('batch_number'))
                ?? $this->nonEmptyString($record->getAttribute('certificate_number')),
        };
    }

    private function rqsSubtitle(Model $record): ?string
    {
        $welderName = $this->nonEmptyString($record->getAttribute('welder_name'));
        $sinete = $this->nonEmptyString($record->getAttribute('sinete'));

        if ($welderName !== null && $sinete !== null) {
            return sprintf('%s (%s)', $welderName, $sinete);
        }

        return $welderName ?? $sinete;
    }

    private function inspectorSubtitle(Model $record): ?string
    {
        $registrationCode = $this->nonEmptyString($record->getAttribute('registration_code'));

        if ($registrationCode !== null) {
            return $registrationCode;
        }

        $level = $record->getAttribute('certification_level');

        if ($level instanceof BackedEnum) {
            $label = $this->optionLabel('inspectors', 'certification_level', (string) $level->value);

            return $label ?? (string) $level->value;
        }

        return $this->nonEmptyString($level);
    }

    private function optionLabel(string $moduleKey, string $columnKey, string $value): ?string
    {
        $column = $this->catalog->get($moduleKey)->column($columnKey);

        if ($column === null) {
            return null;
        }

        foreach ($column->options as $option) {
            if ($option instanceof ModuleColumnOption && $option->value === $value) {
                return $option->label;
            }
        }

        return null;
    }

    private function nonEmptyString(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $string = trim((string) $value);

        return $string === '' ? null : $string;
    }

    /**
     * @param  array<string, mixed>  $a
     * @param  array<string, mixed>  $b
     */
    private function compareItems(array $a, array $b): int
    {
        $bucketCompare = $this->bucketRank($a['bucket']) <=> $this->bucketRank($b['bucket']);

        if ($bucketCompare !== 0) {
            return $bucketCompare;
        }

        $dateCompare = strcmp((string) $a['date'], (string) $b['date']);

        if ($dateCompare !== 0) {
            return $a['bucket'] === self::BUCKET_OVERDUE ? -$dateCompare : $dateCompare;
        }

        $moduleCompare = $this->moduleRank($a['module_key']) <=> $this->moduleRank($b['module_key']);

        if ($moduleCompare !== 0) {
            return $moduleCompare;
        }

        $titleCompare = strcmp(
            mb_strtolower((string) $a['title'], 'UTF-8'),
            mb_strtolower((string) $b['title'], 'UTF-8'),
        );

        if ($titleCompare !== 0) {
            return $titleCompare;
        }

        return strcmp((string) $a['id'], (string) $b['id']);
    }

    private function bucketRank(string $bucket): int
    {
        return (int) array_search($bucket, self::BUCKETS, true);
    }

    private function moduleRank(string $moduleKey): int
    {
        $rank = array_search($moduleKey, self::SOURCE_MODULES, true);

        return $rank === false ? count(self::SOURCE_MODULES) : (int) $rank;
    }

    /**
     * @param  list<array<string, mixed>>  $items
     * @param  list<string>  $enabledModules
     * @return array{
     *     overdue: int,
     *     today: int,
     *     upcoming: int,
     *     total: int,
     *     by_module: array<string, array{overdue: int, today: int, upcoming: int, total: int}>
     * }
     */
    private function summaryFor(array $items, array $enabledModules): array
    {
        $byModule = [];

        foreach ($enabledModules as $moduleKey) {
            $byModule[$moduleKey] = [
                self::BUCKET_OVERDUE => 0,
                self::BUCKET_TODAY => 0,
                self::BUCKET_UPCOMING => 0,
                'total' => 0,
            ];
        }

        $summary = [
            self::BUCKET_OVERDUE => 0,
            self::BUCKET_TODAY => 0,
            self::BUCKET_UPCOMING => 0,
            'total' => 0,
        ];

        foreach ($items as $item) {
            $bucket = (string) $item['bucket'];
            $moduleKey = (string) $item['module_key'];

            $summary[$bucket]++;
            $summary['total']++;
            $byModule[$moduleKey][$bucket]++;
            $byModule[$moduleKey]['total']++;
        }

        $summary['by_module'] = $byModule === [] ? new \stdClass : $byModule;

        return $summary;
    }

    private function bucketFor(string $date, string $todayDate): string
    {
        if ($date < $todayDate) {
            return self::BUCKET_OVERDUE;
        }

        if ($date === $todayDate) {
            return self::BUCKET_TODAY;
        }

        return self::BUCKET_UPCOMING;
    }

    private function dateString(mixed $value): string
    {
        if ($value instanceof \DateTimeInterface) {
            return $value->format('Y-m-d');
        }

        return $value === null ? '' : substr((string) $value, 0, 10);
    }

    private function daysRemaining(string $date, Carbon $today): int
    {
        if ($date === '') {
            return 0;
        }

        $deadline = Carbon::createFromFormat('Y-m-d', $date, 'UTC');

        if ($deadline === false) {
            return 0;
        }

        return (int) round(
            ($deadline->startOfDay()->getTimestamp() - $today->getTimestamp()) / 86_400,
        );
    }

    private function enumValue(BackedEnum|string|null $value): ?string
    {
        if ($value instanceof BackedEnum) {
            return (string) $value->value;
        }

        return $value;
    }
}
