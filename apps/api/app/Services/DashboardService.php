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
 * As contagens dos 12 módulos, juntas e inspeções são consolidadas em uma
 * única query; os vencimentos reutilizam os critérios de
 * `ExpirationAlertService` (WERP-034), a mesma fonte do job de alertas:
 * RQS, certificados de inspetores e calibrações de equipamentos vencidos ou
 * vencendo na janela inclusiva configurável (padrão 30 dias, UTC).
 */
final class DashboardService
{
    public const EXPIRATION_WINDOW_DAYS = ExpirationAlertService::DEFAULT_WINDOW_DAYS;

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

    public function __construct(
        private readonly TenantContext $tenantContext,
        private readonly ExpirationAlertService $expirationAlertService,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function summary(): array
    {
        $tenantId = $this->tenantId();
        $today = Carbon::today();
        $windowDays = $this->expirationAlertService->windowDays();

        [$counts, $jointsByStatus, $inspectionsByResult] = $this->aggregates($tenantId);
        $expirations = $this->expirationAlertService->tenantExpirations(
            $tenantId,
            $today,
            $windowDays,
        );
        $modules = $expirations['modules'];

        return [
            'generated_at' => Carbon::now()->toIso8601String(),
            'window_days' => $windowDays,
            'counts' => $counts,
            'expirations' => [
                'rqs' => $this->dashboardBucket(
                    $modules['rqs'],
                    static fn (array $alert): array => [
                        'id' => (string) $alert['id'],
                        'code' => (string) $alert['code'],
                        'welder_name' => $alert['welder_name'],
                        'expiration_date' => (string) $alert['expiration_date'],
                        'days_remaining' => (int) $alert['days_remaining'],
                        'status' => $alert['status'],
                    ],
                ),
                'inspectors' => $this->dashboardBucket(
                    $modules['inspectors'],
                    static fn (array $alert): array => [
                        'id' => (string) $alert['id'],
                        'name' => (string) $alert['name'],
                        'registration_code' => $alert['registration_code'],
                        'certification_level' => $alert['certification_level'],
                        'expiration_date' => (string) $alert['expiration_date'],
                        'days_remaining' => (int) $alert['days_remaining'],
                        'status' => $alert['status'],
                    ],
                ),
                'equipments' => $this->dashboardBucket(
                    $modules['equipments'],
                    static fn (array $alert): array => [
                        'id' => (string) $alert['id'],
                        'name' => (string) $alert['name'],
                        'serial_number' => (string) $alert['serial_number'],
                        'calibration_expiration_date' => (string) $alert['calibration_expiration_date'],
                        'days_remaining' => (int) $alert['days_remaining'],
                        'status' => $alert['status'],
                    ],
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
     * Monta o bucket do Dashboard com contagens exatas e até 5 itens por
     * lista, mantendo a ordenação calculada pelo serviço de vencimentos.
     *
     * @param  array{expired: list<array<string, mixed>>, expiring_soon: list<array<string, mixed>>}  $module
     * @param  callable(array<string, mixed>): array<string, mixed>  $mapper
     * @return array{
     *     expiring_soon: int,
     *     expired: int,
     *     expiring_soon_items: list<array<string, mixed>>,
     *     expired_items: list<array<string, mixed>>
     * }
     */
    private function dashboardBucket(array $module, callable $mapper): array
    {
        return [
            'expiring_soon' => count($module['expiring_soon']),
            'expired' => count($module['expired']),
            'expiring_soon_items' => array_map(
                $mapper,
                array_slice($module['expiring_soon'], 0, self::EXPIRATION_ITEM_LIMIT),
            ),
            'expired_items' => array_map(
                $mapper,
                array_slice($module['expired'], 0, self::EXPIRATION_ITEM_LIMIT),
            ),
        ];
    }
}
