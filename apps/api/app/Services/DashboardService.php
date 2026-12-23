<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\InspectionResult;
use App\Enums\JointStatus;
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
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * Indicadores do Dashboard (WERP-026) para o tenant autenticado.
 *
 * Todas as consultas respeitam o `TenantContext` (filtro explícito por
 * `tenant_id` + RLS) e ignoram registros deletados (`deleted_at is null`).
 * As consultas são consolidadas para minimizar idas ao banco: em conexões
 * remotas (ex.: Supabase Session Pooler) cada round-trip custa centenas de ms,
 * então o resumo inteiro é resolvido em três queries.
 *
 * As contagens de vencimento usam janela inclusiva de 30 dias a partir de hoje
 * (UTC):
 * - vencida: data anterior a hoje;
 * - vencendo: de hoje até hoje + 30 dias (inclusive).
 */
final class DashboardService
{
    public const EXPIRATION_WINDOW_DAYS = 30;

    /** Quantidade máxima de itens retornada em cada lista de vencimentos. */
    public const EXPIRATION_ITEM_LIMIT = 5;

    /**
     * Módulos do catálogo (ordem oficial) associados aos seus models.
     *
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

    public function __construct(private readonly TenantContext $tenantContext) {}

    /**
     * @return array<string, mixed>
     */
    public function summary(): array
    {
        $tenantId = $this->tenantId();
        $today = Carbon::today();
        $windowEnd = $today->copy()->addDays(self::EXPIRATION_WINDOW_DAYS);
        $todayDate = $today->toDateString();
        $windowEndDate = $windowEnd->toDateString();

        [$counts, $jointsByStatus, $inspectionsByResult] = $this->aggregates($tenantId);

        return [
            'generated_at' => Carbon::now()->toIso8601String(),
            'window_days' => self::EXPIRATION_WINDOW_DAYS,
            'counts' => $counts,
            'expirations' => [
                'rqs' => $this->rqsExpirations($tenantId, $today, $todayDate, $windowEndDate),
                'equipments' => $this->equipmentExpirations(
                    $tenantId,
                    $today,
                    $todayDate,
                    $windowEndDate,
                ),
            ],
            'joints_by_status' => $jointsByStatus,
            'inspections_by_result' => $inspectionsByResult,
        ];
    }

    private function tenantId(): string
    {
        $tenantId = $this->tenantContext->id();

        if ($tenantId === null) {
            throw new LogicException('TenantContext não definido para o resumo do dashboard.');
        }

        return $tenantId;
    }

    /**
     * Resolve em uma única query as contagens dos 12 módulos, os totais de
     * juntas por status e de inspeções por resultado.
     *
     * @return array{
     *     0: array<string, int>,
     *     1: array<string, int>,
     *     2: array<string, int>
     * }
     */
    private function aggregates(string $tenantId): array
    {
        $parts = [];

        foreach (self::MODULE_MODELS as $key => $modelClass) {
            $table = (new $modelClass)->getTable();
            $parts[] = sprintf(
                "select 'module' as section, '%s' as item, count(*) as total from \"%s\" where tenant_id = ? and deleted_at is null",
                $key,
                $table,
            );
        }

        $parts[] = "select 'joint_status' as section, status as item, count(*) as total from \"joints\" where tenant_id = ? and deleted_at is null group by status";
        $parts[] = "select 'inspection_result' as section, result as item, count(*) as total from \"inspections\" where tenant_id = ? and deleted_at is null group by result";

        $rows = DB::select(
            implode(' union all ', $parts),
            array_fill(0, count(self::MODULE_MODELS) + 2, $tenantId),
        );

        $counts = array_fill_keys(array_keys(self::MODULE_MODELS), 0);
        $jointRaw = [];
        $inspectionRaw = [];

        foreach ($rows as $row) {
            $item = (string) $row->item;
            $total = (int) $row->total;

            match ((string) $row->section) {
                'module' => $counts[$item] = $total,
                'joint_status' => $jointRaw[$item] = $total,
                'inspection_result' => $inspectionRaw[$item] = $total,
                default => null,
            };
        }

        $jointsByStatus = [];
        foreach (JointStatus::cases() as $status) {
            $jointsByStatus[$status->value] = $jointRaw[$status->value] ?? 0;
        }

        $inspectionsByResult = [];
        foreach (InspectionResult::cases() as $result) {
            $inspectionsByResult[$result->value] = $inspectionRaw[$result->value] ?? 0;
        }

        return [$counts, $jointsByStatus, $inspectionsByResult];
    }

    /**
     * Busca em uma única query as contagens e os itens (até o limite) das
     * janelas de vencimento/vencidas de RQS, já com o nome do soldador.
     *
     * @return array{
     *     expiring_soon: int,
     *     expired: int,
     *     expiring_soon_items: list<array<string, mixed>>,
     *     expired_items: list<array<string, mixed>>
     * }
     */
    private function rqsExpirations(
        string $tenantId,
        Carbon $today,
        string $todayDate,
        string $windowEndDate,
    ): array {
        $rows = DB::select(
            sprintf(
                <<<'SQL'
                    with base as (
                        select r.id, r.tenant_id, r.code, r.welder_id, r.expiration_date, r.status,
                               case when r.expiration_date < ? then 'expired' else 'expiring_soon' end as bucket
                        from "rqs" r
                        where r.tenant_id = ?
                          and r.deleted_at is null
                          and r.expiration_date is not null
                          and r.expiration_date <= ?
                    ),
                    ranked as (
                        select base.id, base.tenant_id, base.code, base.welder_id,
                               base.expiration_date, base.status, base.bucket,
                               row_number() over (
                                   partition by base.bucket
                                   order by
                                       case when base.bucket = 'expired' then base.expiration_date end desc,
                                       case when base.bucket = 'expiring_soon' then base.expiration_date end asc,
                                       base.code asc
                               ) as rn,
                               count(*) over (partition by base.bucket) as bucket_total
                        from base
                    )
                    select ranked.id, ranked.code, ranked.expiration_date, ranked.status,
                           ranked.bucket, ranked.bucket_total, w.name as welder_name
                    from ranked
                    left join "welders" w
                      on w.id = ranked.welder_id
                     and w.tenant_id = ranked.tenant_id
                     and w.deleted_at is null
                    where ranked.rn <= %d
                    order by ranked.bucket, ranked.rn
                    SQL,
                self::EXPIRATION_ITEM_LIMIT,
            ),
            [$todayDate, $tenantId, $windowEndDate],
        );

        $result = [
            'expiring_soon' => 0,
            'expired' => 0,
            'expiring_soon_items' => [],
            'expired_items' => [],
        ];

        foreach ($rows as $row) {
            $bucket = (string) $row->bucket;
            $total = (int) $row->bucket_total;
            $expirationDate = $this->dateString($row->expiration_date);
            $item = [
                'id' => (string) $row->id,
                'code' => (string) $row->code,
                'welder_name' => $row->welder_name !== null ? (string) $row->welder_name : null,
                'expiration_date' => $expirationDate,
                'days_remaining' => $this->daysRemaining($expirationDate, $today),
                'status' => $row->status !== null ? (string) $row->status : null,
            ];

            if ($bucket === 'expired') {
                $result['expired'] = $total;
                $result['expired_items'][] = $item;
            } elseif ($bucket === 'expiring_soon') {
                $result['expiring_soon'] = $total;
                $result['expiring_soon_items'][] = $item;
            }
        }

        return $result;
    }

    /**
     * Busca em uma única query as contagens e os itens (até o limite) das
     * calibrações vencidas/vencendo de equipamentos.
     *
     * @return array{
     *     expiring_soon: int,
     *     expired: int,
     *     expiring_soon_items: list<array<string, mixed>>,
     *     expired_items: list<array<string, mixed>>
     * }
     */
    private function equipmentExpirations(
        string $tenantId,
        Carbon $today,
        string $todayDate,
        string $windowEndDate,
    ): array {
        $rows = DB::select(
            sprintf(
                <<<'SQL'
                    with base as (
                        select e.id, e.name, e.serial_number, e.calibration_expiration_date, e.status,
                               case when e.calibration_expiration_date < ? then 'expired' else 'expiring_soon' end as bucket
                        from "equipments" e
                        where e.tenant_id = ?
                          and e.deleted_at is null
                          and e.calibration_expiration_date is not null
                          and e.calibration_expiration_date <= ?
                    ),
                    ranked as (
                        select base.id, base.name, base.serial_number, base.calibration_expiration_date,
                               base.status, base.bucket,
                               row_number() over (
                                   partition by base.bucket
                                   order by
                                       case when base.bucket = 'expired' then base.calibration_expiration_date end desc,
                                       case when base.bucket = 'expiring_soon' then base.calibration_expiration_date end asc,
                                       base.name asc
                               ) as rn,
                               count(*) over (partition by base.bucket) as bucket_total
                        from base
                    )
                    select ranked.id, ranked.name, ranked.serial_number,
                           ranked.calibration_expiration_date, ranked.status,
                           ranked.bucket, ranked.bucket_total
                    from ranked
                    where ranked.rn <= %d
                    order by ranked.bucket, ranked.rn
                    SQL,
                self::EXPIRATION_ITEM_LIMIT,
            ),
            [$todayDate, $tenantId, $windowEndDate],
        );

        $result = [
            'expiring_soon' => 0,
            'expired' => 0,
            'expiring_soon_items' => [],
            'expired_items' => [],
        ];

        foreach ($rows as $row) {
            $bucket = (string) $row->bucket;
            $total = (int) $row->bucket_total;
            $expirationDate = $this->dateString($row->calibration_expiration_date);
            $item = [
                'id' => (string) $row->id,
                'name' => (string) $row->name,
                'serial_number' => (string) $row->serial_number,
                'calibration_expiration_date' => $expirationDate,
                'days_remaining' => $this->daysRemaining($expirationDate, $today),
                'status' => $row->status !== null ? (string) $row->status : null,
            ];

            if ($bucket === 'expired') {
                $result['expired'] = $total;
                $result['expired_items'][] = $item;
            } elseif ($bucket === 'expiring_soon') {
                $result['expiring_soon'] = $total;
                $result['expiring_soon_items'][] = $item;
            }
        }

        return $result;
    }

    private function dateString(mixed $value): string
    {
        if ($value instanceof \DateTimeInterface) {
            return $value->format('Y-m-d');
        }

        return $value === null ? '' : substr((string) $value, 0, 10);
    }

    /**
     * Dias (UTC) entre hoje e a data informada; negativo quando já venceu.
     */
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
}
