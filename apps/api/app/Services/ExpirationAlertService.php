<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\AuditAction;
use App\Models\Equipment;
use App\Models\Inspector;
use App\Models\Rqs;
use BackedEnum;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Alertas de vencimento (WERP-034) por tenant.
 *
 * Fonte única dos critérios de vencimento compartilhados com o Dashboard
 * (WERP-026): referência `Carbon::today()` em UTC, janela inclusiva
 * configurável (`expiration_alerts.window_days`, padrão 30 dias):
 * - vencido: data anterior a hoje;
 * - vencendo: de hoje até hoje + janela (inclusive).
 *
 * Cobre RQS de soldadores, certificados/validade de inspetores e calibração
 * de equipamentos. Registros soft-deleted e de outros tenants nunca entram
 * (BelongsToTenant + SoftDeletes + filtro explícito por `tenant_id`).
 *
 * A execução é somente leitura: não cria linhas de alerta, então repetir o
 * job no mesmo dia produz o mesmo resultado sem duplicar dados. Cada tenant
 * processado recebe uma entrada de auditoria (`entity_type = job`,
 * `action = job`) com o resumo da execução.
 */
final class ExpirationAlertService
{
    public const DEFAULT_WINDOW_DAYS = 30;

    public const BUCKET_EXPIRED = 'expired';

    public const BUCKET_EXPIRING_SOON = 'expiring_soon';

    /**
     * @var list<string>
     */
    public const MODULES = ['rqs', 'inspectors', 'equipments'];

    public function __construct(
        private readonly TenantContext $tenantContext,
        private readonly AuditService $auditService,
    ) {}

    public function windowDays(?int $override = null): int
    {
        if ($override !== null) {
            return max(0, $override);
        }

        $configured = config('expiration_alerts.window_days', self::DEFAULT_WINDOW_DAYS);

        if (! is_numeric($configured)) {
            return self::DEFAULT_WINDOW_DAYS;
        }

        return max(0, (int) $configured);
    }

    /**
     * Executa a verificação em todos os tenants, registra auditoria por tenant
     * e retorna o resumo consolidado.
     *
     * @return array{
     *     checkedAt: string,
     *     windowDays: int,
     *     tenantsProcessed: int,
     *     alerts: list<array<string, mixed>>
     * }
     */
    public function run(?Carbon $now = null, ?int $windowDays = null): array
    {
        $now = ($now ?? Carbon::now())->copy();
        $today = $now->copy()->startOfDay();
        $resolvedWindowDays = $this->windowDays($windowDays);
        $checkedAt = $now->toIso8601String();
        $tenantIds = $this->tenantIds();
        $alerts = [];

        foreach ($tenantIds as $tenantId) {
            $tenantAlerts = $this->tenantContext->run(
                $tenantId,
                function () use ($tenantId, $today, $resolvedWindowDays, $checkedAt): array {
                    $expirations = $this->tenantExpirations(
                        $tenantId,
                        $today,
                        $resolvedWindowDays,
                    );
                    $flatAlerts = $this->flatten($expirations);

                    $this->auditService->record(
                        'job',
                        null,
                        AuditAction::Job,
                        [
                            'job' => 'expiration_alerts',
                            'checked_at' => $checkedAt,
                            'window_days' => $resolvedWindowDays,
                            'counts' => $this->counts($expirations),
                            'alerts' => $flatAlerts,
                        ],
                    );

                    return $flatAlerts;
                },
            );

            foreach ($tenantAlerts as $alert) {
                $alerts[] = $alert;
            }
        }

        return [
            'checkedAt' => $checkedAt,
            'windowDays' => $resolvedWindowDays,
            'tenantsProcessed' => count($tenantIds),
            'alerts' => $alerts,
        ];
    }

    /**
     * Coleta os vencimentos/vencimentos próximos de um tenant já em contexto.
     *
     * @return array{
     *     window_days: int,
     *     modules: array<string, array{
     *         expired: list<array<string, mixed>>,
     *         expiring_soon: list<array<string, mixed>>
     *     }>
     * }
     */
    public function tenantExpirations(
        string $tenantId,
        ?Carbon $today = null,
        ?int $windowDays = null,
    ): array {
        $today = ($today ?? Carbon::today())->copy()->startOfDay();
        $resolvedWindowDays = $this->windowDays($windowDays);
        $windowEndDate = $today->copy()->addDays($resolvedWindowDays)->toDateString();

        $rqsRecords = Rqs::query()
            ->with(['welder:id,name'])
            ->where('tenant_id', $tenantId)
            ->whereNotNull('expiration_date')
            ->whereDate('expiration_date', '<=', $windowEndDate)
            ->get();

        $inspectorRecords = Inspector::query()
            ->where('tenant_id', $tenantId)
            ->whereNotNull('expiration_date')
            ->whereDate('expiration_date', '<=', $windowEndDate)
            ->get();

        $equipmentRecords = Equipment::query()
            ->where('tenant_id', $tenantId)
            ->whereNotNull('calibration_expiration_date')
            ->whereDate('calibration_expiration_date', '<=', $windowEndDate)
            ->get();

        return [
            'window_days' => $resolvedWindowDays,
            'modules' => [
                'rqs' => $this->partition(
                    $rqsRecords,
                    fn (Rqs $rqs): array => $this->rqsAlert($rqs, $tenantId, $today),
                    static fn (array $alert): string => (string) $alert['code'],
                ),
                'inspectors' => $this->partition(
                    $inspectorRecords,
                    fn (Inspector $inspector): array => $this->inspectorAlert($inspector, $tenantId, $today),
                    static fn (array $alert): string => (string) $alert['name'],
                ),
                'equipments' => $this->partition(
                    $equipmentRecords,
                    fn (Equipment $equipment): array => $this->equipmentAlert($equipment, $tenantId, $today),
                    static fn (array $alert): string => (string) $alert['name'],
                ),
            ],
        ];
    }

    /**
     * @param  Collection<int, Model>  $records
     * @param  callable(Model): array<string, mixed>  $mapper
     * @param  callable(array<string, mixed>): string  $label
     * @return array{expired: list<array<string, mixed>>, expiring_soon: list<array<string, mixed>>}
     */
    private function partition(Collection $records, callable $mapper, callable $label): array
    {
        $expired = [];
        $expiringSoon = [];

        foreach ($records as $record) {
            $alert = $mapper($record);

            if ($alert['bucket'] === self::BUCKET_EXPIRED) {
                $expired[] = $alert;
            } else {
                $expiringSoon[] = $alert;
            }
        }

        usort($expired, static function (array $a, array $b) use ($label): int {
            $byDate = strcmp((string) $b['expiration_date'], (string) $a['expiration_date']);

            return $byDate !== 0 ? $byDate : strcmp($label($a), $label($b));
        });

        usort($expiringSoon, static function (array $a, array $b) use ($label): int {
            $byDate = strcmp((string) $a['expiration_date'], (string) $b['expiration_date']);

            return $byDate !== 0 ? $byDate : strcmp($label($a), $label($b));
        });

        return [
            'expired' => $expired,
            'expiring_soon' => $expiringSoon,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function rqsAlert(Rqs $rqs, string $tenantId, Carbon $today): array
    {
        $date = $this->dateString($rqs->expiration_date);

        return [
            'id' => (string) $rqs->id,
            'tenant_id' => $tenantId,
            'module' => 'rqs',
            'bucket' => $this->bucketFor($date, $today),
            'expiration_date' => $date,
            'days_remaining' => $this->daysRemaining($date, $today),
            'status' => $this->enumValue($rqs->status),
            'code' => (string) $rqs->code,
            'welder_id' => $rqs->welder_id !== null ? (string) $rqs->welder_id : null,
            'welder_name' => $rqs->welder?->name,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function inspectorAlert(Inspector $inspector, string $tenantId, Carbon $today): array
    {
        $date = $this->dateString($inspector->expiration_date);

        return [
            'id' => (string) $inspector->id,
            'tenant_id' => $tenantId,
            'module' => 'inspectors',
            'bucket' => $this->bucketFor($date, $today),
            'expiration_date' => $date,
            'days_remaining' => $this->daysRemaining($date, $today),
            'status' => $this->enumValue($inspector->status),
            'name' => (string) $inspector->name,
            'registration_code' => $inspector->registration_code !== null
                ? (string) $inspector->registration_code
                : null,
            'certification_level' => $this->enumValue($inspector->certification_level),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function equipmentAlert(Equipment $equipment, string $tenantId, Carbon $today): array
    {
        $date = $this->dateString($equipment->calibration_expiration_date);

        return [
            'id' => (string) $equipment->id,
            'tenant_id' => $tenantId,
            'module' => 'equipments',
            'bucket' => $this->bucketFor($date, $today),
            'expiration_date' => $date,
            'calibration_expiration_date' => $date,
            'days_remaining' => $this->daysRemaining($date, $today),
            'status' => $this->enumValue($equipment->status),
            'name' => (string) $equipment->name,
            'serial_number' => (string) $equipment->serial_number,
        ];
    }

    /**
     * @param  array{modules: array<string, array<string, list<array<string, mixed>>>>}  $expirations
     * @return list<array<string, mixed>>
     */
    private function flatten(array $expirations): array
    {
        $alerts = [];

        foreach (self::MODULES as $module) {
            foreach ([self::BUCKET_EXPIRED, self::BUCKET_EXPIRING_SOON] as $bucket) {
                foreach ($expirations['modules'][$module][$bucket] as $alert) {
                    $alerts[] = $alert;
                }
            }
        }

        return $alerts;
    }

    /**
     * @param  array{modules: array<string, array<string, list<array<string, mixed>>>>}  $expirations
     * @return array{
     *     total: int,
     *     expired: int,
     *     expiring_soon: int,
     *     by_module: array<string, array{expired: int, expiring_soon: int, total: int}>
     * }
     */
    private function counts(array $expirations): array
    {
        $total = 0;
        $expired = 0;
        $expiringSoon = 0;
        $byModule = [];

        foreach (self::MODULES as $module) {
            $moduleExpired = count($expirations['modules'][$module][self::BUCKET_EXPIRED]);
            $moduleExpiringSoon = count($expirations['modules'][$module][self::BUCKET_EXPIRING_SOON]);

            $byModule[$module] = [
                'expired' => $moduleExpired,
                'expiring_soon' => $moduleExpiringSoon,
                'total' => $moduleExpired + $moduleExpiringSoon,
            ];

            $expired += $moduleExpired;
            $expiringSoon += $moduleExpiringSoon;
            $total += $moduleExpired + $moduleExpiringSoon;
        }

        return [
            'total' => $total,
            'expired' => $expired,
            'expiring_soon' => $expiringSoon,
            'by_module' => $byModule,
        ];
    }

    /**
     * Lista os tenants de forma segura: no PostgreSQL a tabela `tenants` tem
     * RLS e o runtime não tem contexto de tenant, então usa a função
     * SECURITY DEFINER `werp_job_list_tenant_ids()` (retorna apenas IDs).
     *
     * @return list<string>
     */
    private function tenantIds(): array
    {
        if (DB::connection()->getDriverName() === 'pgsql') {
            $rows = DB::select('select tenant_id from werp_job_list_tenant_ids()');

            return array_map(
                static fn (object $row): string => (string) $row->tenant_id,
                $rows,
            );
        }

        return DB::table('tenants')
            ->orderBy('id')
            ->pluck('id')
            ->map(static fn (mixed $id): string => (string) $id)
            ->all();
    }

    private function bucketFor(string $date, Carbon $today): string
    {
        return $date < $today->toDateString()
            ? self::BUCKET_EXPIRED
            : self::BUCKET_EXPIRING_SOON;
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

        $expiration = Carbon::createFromFormat('Y-m-d', $date, 'UTC');

        if ($expiration === false) {
            return 0;
        }

        return (int) round(
            ($expiration->startOfDay()->getTimestamp() - $today->getTimestamp()) / 86_400,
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
