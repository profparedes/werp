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
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * Indicadores do Dashboard (WERP-026) para o tenant autenticado.
 *
 * Todas as consultas usam os models de domínio (`BelongsToTenant` +
 * `SoftDeletes`), portanto respeitam automaticamente o `TenantContext` e
 * ignoram registros deletados. As contagens de vencimento usam janela
 * inclusiva de 30 dias a partir de hoje (UTC):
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

        return [
            'generated_at' => Carbon::now()->toIso8601String(),
            'window_days' => self::EXPIRATION_WINDOW_DAYS,
            'counts' => $this->moduleCounts($tenantId),
            'expirations' => [
                'rqs' => $this->rqsExpirations($tenantId, $today, $todayDate, $windowEndDate),
                'equipments' => $this->equipmentExpirations(
                    $tenantId,
                    $today,
                    $todayDate,
                    $windowEndDate,
                ),
            ],
            'joints_by_status' => $this->jointsByStatus($tenantId),
            'inspections_by_result' => $this->inspectionsByResult($tenantId),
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
     * @return array<string, int>
     */
    private function moduleCounts(string $tenantId): array
    {
        $counts = [];

        foreach (self::MODULE_MODELS as $key => $modelClass) {
            $counts[$key] = $modelClass::query()
                ->where('tenant_id', $tenantId)
                ->count();
        }

        return $counts;
    }

    /**
     * @return array<string, int>
     */
    private function jointsByStatus(string $tenantId): array
    {
        $raw = Joint::query()
            ->where('tenant_id', $tenantId)
            ->select('status', DB::raw('count(*) as total'))
            ->groupBy('status')
            ->pluck('total', 'status');

        $counts = [];

        foreach (JointStatus::cases() as $status) {
            $counts[$status->value] = (int) ($raw[$status->value] ?? 0);
        }

        return $counts;
    }

    /**
     * @return array<string, int>
     */
    private function inspectionsByResult(string $tenantId): array
    {
        $raw = Inspection::query()
            ->where('tenant_id', $tenantId)
            ->select('result', DB::raw('count(*) as total'))
            ->groupBy('result')
            ->pluck('total', 'result');

        $counts = [];

        foreach (InspectionResult::cases() as $result) {
            $counts[$result->value] = (int) ($raw[$result->value] ?? 0);
        }

        return $counts;
    }

    /**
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
        $stats = Rqs::query()
            ->where('tenant_id', $tenantId)
            ->selectRaw(
                'COALESCE(SUM(CASE WHEN expiration_date < ? THEN 1 ELSE 0 END), 0) AS expired_count',
                [$todayDate],
            )
            ->selectRaw(
                'COALESCE(SUM(CASE WHEN expiration_date >= ? AND expiration_date <= ? THEN 1 ELSE 0 END), 0) AS expiring_soon_count',
                [$todayDate, $windowEndDate],
            )
            ->first();

        $expiringSoon = $this->rqsQuery($tenantId)
            ->whereBetween('expiration_date', [$todayDate, $windowEndDate])
            ->orderBy('expiration_date')
            ->orderBy('code')
            ->limit(self::EXPIRATION_ITEM_LIMIT)
            ->get()
            ->map(fn (Rqs $rqs): array => $this->rqsExpirationItem($rqs, $today))
            ->all();

        $expired = $this->rqsQuery($tenantId)
            ->where('expiration_date', '<', $todayDate)
            ->orderByDesc('expiration_date')
            ->orderBy('code')
            ->limit(self::EXPIRATION_ITEM_LIMIT)
            ->get()
            ->map(fn (Rqs $rqs): array => $this->rqsExpirationItem($rqs, $today))
            ->all();

        return [
            'expiring_soon' => (int) ($stats?->getAttribute('expiring_soon_count') ?? 0),
            'expired' => (int) ($stats?->getAttribute('expired_count') ?? 0),
            'expiring_soon_items' => $expiringSoon,
            'expired_items' => $expired,
        ];
    }

    /**
     * @return Builder<Rqs>
     */
    private function rqsQuery(string $tenantId): Builder
    {
        return Rqs::query()
            ->where('tenant_id', $tenantId)
            ->select(['id', 'code', 'welder_id', 'expiration_date', 'status'])
            ->with('welder:id,name');
    }

    /**
     * @return array<string, mixed>
     */
    private function rqsExpirationItem(Rqs $rqs, Carbon $today): array
    {
        $expirationDate = $rqs->expiration_date?->format('Y-m-d') ?? '';

        return [
            'id' => (string) $rqs->id,
            'code' => (string) $rqs->code,
            'welder_name' => $rqs->welder?->name,
            'expiration_date' => $expirationDate,
            'days_remaining' => $this->daysRemaining($expirationDate, $today),
            'status' => $rqs->status?->value,
        ];
    }

    /**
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
        $stats = Equipment::query()
            ->where('tenant_id', $tenantId)
            ->selectRaw(
                'COALESCE(SUM(CASE WHEN calibration_expiration_date < ? THEN 1 ELSE 0 END), 0) AS expired_count',
                [$todayDate],
            )
            ->selectRaw(
                'COALESCE(SUM(CASE WHEN calibration_expiration_date >= ? AND calibration_expiration_date <= ? THEN 1 ELSE 0 END), 0) AS expiring_soon_count',
                [$todayDate, $windowEndDate],
            )
            ->first();

        $expiringSoon = $this->equipmentQuery($tenantId)
            ->whereBetween('calibration_expiration_date', [$todayDate, $windowEndDate])
            ->orderBy('calibration_expiration_date')
            ->orderBy('name')
            ->limit(self::EXPIRATION_ITEM_LIMIT)
            ->get()
            ->map(fn (Equipment $equipment): array => $this->equipmentExpirationItem($equipment, $today))
            ->all();

        $expired = $this->equipmentQuery($tenantId)
            ->where('calibration_expiration_date', '<', $todayDate)
            ->orderByDesc('calibration_expiration_date')
            ->orderBy('name')
            ->limit(self::EXPIRATION_ITEM_LIMIT)
            ->get()
            ->map(fn (Equipment $equipment): array => $this->equipmentExpirationItem($equipment, $today))
            ->all();

        return [
            'expiring_soon' => (int) ($stats?->getAttribute('expiring_soon_count') ?? 0),
            'expired' => (int) ($stats?->getAttribute('expired_count') ?? 0),
            'expiring_soon_items' => $expiringSoon,
            'expired_items' => $expired,
        ];
    }

    /**
     * @return Builder<Equipment>
     */
    private function equipmentQuery(string $tenantId): Builder
    {
        return Equipment::query()
            ->where('tenant_id', $tenantId)
            ->select([
                'id',
                'name',
                'serial_number',
                'calibration_expiration_date',
                'status',
            ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function equipmentExpirationItem(Equipment $equipment, Carbon $today): array
    {
        $expirationDate = $equipment->calibration_expiration_date?->format('Y-m-d') ?? '';

        return [
            'id' => (string) $equipment->id,
            'name' => (string) $equipment->name,
            'serial_number' => (string) $equipment->serial_number,
            'calibration_expiration_date' => $expirationDate,
            'days_remaining' => $this->daysRemaining($expirationDate, $today),
            'status' => $equipment->status?->value,
        ];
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
