<?php

declare(strict_types=1);

namespace Tests\Feature\Dashboard;

use App\Enums\InspectionResult;
use App\Enums\InspectionType;
use App\Enums\JointStatus;
use App\Enums\RqsStatus;
use App\Enums\UserRole;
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
use App\Models\Tenant;
use App\Models\User;
use App\Models\Welder;
use App\Services\DashboardService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Tests\TestCase;

class DashboardSummaryTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_dashboard_summary_requires_authentication(): void
    {
        $this->getJson('/api/dashboard/summary')
            ->assertUnauthorized()
            ->assertJsonPath('error.code', 'UNAUTHENTICATED');
    }

    public function test_empty_tenant_returns_zeroed_counts_and_empty_lists(): void
    {
        [, $token] = $this->tenantAndToken(UserRole::Viewer);

        $response = $this->asToken($token)->getJson('/api/dashboard/summary');

        $response->assertOk()
            ->assertJsonPath('data.window_days', DashboardService::EXPIRATION_WINDOW_DAYS)
            ->assertJsonStructure([
                'data' => [
                    'generated_at',
                    'window_days',
                    'counts',
                    'expirations' => [
                        'rqs' => [
                            'expiring_soon',
                            'expired',
                            'expiring_soon_items',
                            'expired_items',
                        ],
                        'inspectors' => [
                            'expiring_soon',
                            'expired',
                            'expiring_soon_items',
                            'expired_items',
                        ],
                        'equipments' => [
                            'expiring_soon',
                            'expired',
                            'expiring_soon_items',
                            'expired_items',
                        ],
                    ],
                    'joints_by_status',
                    'inspections_by_result',
                ],
            ]);

        foreach ($this->moduleKeys() as $key) {
            $response->assertJsonPath("data.counts.{$key}", 0);
        }

        $response->assertJsonPath('data.expirations.rqs.expiring_soon', 0)
            ->assertJsonPath('data.expirations.rqs.expired', 0)
            ->assertJsonPath('data.expirations.rqs.expiring_soon_items', [])
            ->assertJsonPath('data.expirations.rqs.expired_items', [])
            ->assertJsonPath('data.expirations.inspectors.expiring_soon', 0)
            ->assertJsonPath('data.expirations.inspectors.expired', 0)
            ->assertJsonPath('data.expirations.inspectors.expiring_soon_items', [])
            ->assertJsonPath('data.expirations.inspectors.expired_items', [])
            ->assertJsonPath('data.expirations.equipments.expiring_soon', 0)
            ->assertJsonPath('data.expirations.equipments.expired', 0)
            ->assertJsonPath('data.expirations.equipments.expiring_soon_items', [])
            ->assertJsonPath('data.expirations.equipments.expired_items', [])
            ->assertJsonPath('data.joints_by_status', [
                'pending' => 0,
                'welded' => 0,
                'approved' => 0,
                'rejected' => 0,
            ])
            ->assertJsonPath('data.inspections_by_result', [
                'approved' => 0,
                'rejected' => 0,
                'pending' => 0,
            ]);
    }

    public function test_counts_active_records_of_the_tenant_and_ignores_deleted_and_other_tenant_rows(): void
    {
        [$tenantA, $tokenA] = $this->tenantAndToken();
        $base = $this->baseRegisters($tenantA);

        // Segunda empresa ativa e uma empresa deletada (não deve contar).
        Company::factory()->create(['tenant_id' => $tenantA->id]);
        Company::factory()->create(['tenant_id' => $tenantA->id])->delete();

        Rqs::factory()->create([
            'tenant_id' => $tenantA->id,
            'welder_id' => $base['welder']->id,
            'issue_date' => '2025-01-01',
            'expiration_date' => '2027-01-01',
        ]);

        Ieis::factory()->create([
            'tenant_id' => $tenantA->id,
            'eps_id' => $base['eps']->id,
            'project_id' => $base['project']->id,
        ]);

        $joint = $this->joint($tenantA, $base);
        $this->inspection($tenantA, $base, $joint);

        // Outro tenant com dados que não podem vazar para o tenant A.
        [$tenantB, $tokenB] = $this->tenantAndToken();
        $baseB = $this->baseRegisters($tenantB);
        Rqs::factory()->count(2)->create([
            'tenant_id' => $tenantB->id,
            'welder_id' => $baseB['welder']->id,
        ]);
        $this->joint($tenantB, $baseB);
        Company::factory()->count(3)->create(['tenant_id' => $tenantB->id]);

        $response = $this->asToken($tokenA)->getJson('/api/dashboard/summary');

        $response->assertOk()
            ->assertJsonPath('data.counts.companies', 2)
            ->assertJsonPath('data.counts.projects', 1)
            ->assertJsonPath('data.counts.welders', 1)
            ->assertJsonPath('data.counts.rqs', 1)
            ->assertJsonPath('data.counts.inspectors', 1)
            ->assertJsonPath('data.counts.equipments', 1)
            ->assertJsonPath('data.counts.consumables', 1)
            ->assertJsonPath('data.counts.rqps', 1)
            ->assertJsonPath('data.counts.eps', 1)
            ->assertJsonPath('data.counts.ieis', 1)
            ->assertJsonPath('data.counts.joints', 1)
            ->assertJsonPath('data.counts.inspections', 1);

        Auth::forgetGuards();

        $this->asToken($tokenB)->getJson('/api/dashboard/summary')
            ->assertOk()
            ->assertJsonPath('data.counts.companies', 4)
            ->assertJsonPath('data.counts.projects', 1)
            ->assertJsonPath('data.counts.welders', 1)
            ->assertJsonPath('data.counts.rqs', 2)
            ->assertJsonPath('data.counts.equipments', 1)
            ->assertJsonPath('data.counts.joints', 1)
            ->assertJsonPath('data.counts.inspections', 0);
    }

    public function test_summary_returns_joints_by_status_and_inspections_by_result(): void
    {
        [$tenant, $token] = $this->tenantAndToken();
        $base = $this->baseRegisters($tenant);

        $pending = $this->joint($tenant, $base, ['status' => JointStatus::Pending]);
        $this->joint($tenant, $base, ['status' => JointStatus::Pending]);
        $welded = $this->joint($tenant, $base, ['status' => JointStatus::Welded]);
        $approved = $this->joint($tenant, $base, ['status' => JointStatus::Approved]);
        $rejected = $this->joint($tenant, $base, ['status' => JointStatus::Rejected]);
        $deleted = $this->joint($tenant, $base, ['status' => JointStatus::Rejected]);
        $deleted->delete();

        $this->inspection($tenant, $base, $pending, ['result' => InspectionResult::Approved]);
        $this->inspection($tenant, $base, $welded, ['result' => InspectionResult::Approved]);
        $this->inspection($tenant, $base, $approved, ['result' => InspectionResult::Pending]);
        $this->inspection($tenant, $base, $rejected, ['result' => InspectionResult::Rejected]);
        $deletedInspection = $this->inspection($tenant, $base, $pending, [
            'result' => InspectionResult::Rejected,
        ]);
        $deletedInspection->delete();

        $response = $this->asToken($token)->getJson('/api/dashboard/summary');

        $response->assertOk()
            ->assertJsonPath('data.counts.joints', 5)
            ->assertJsonPath('data.counts.inspections', 4)
            ->assertJsonPath('data.joints_by_status', [
                'pending' => 2,
                'welded' => 1,
                'approved' => 1,
                'rejected' => 1,
            ])
            ->assertJsonPath('data.inspections_by_result', [
                'approved' => 2,
                'rejected' => 1,
                'pending' => 1,
            ]);
    }

    public function test_expiration_window_counts_and_lists_rqs_and_equipment_calibrations(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-06-15 12:00:00', 'UTC'));

        [$tenant, $token] = $this->tenantAndToken();
        $base = $this->baseRegisters($tenant);
        $base['equipment']->update(['calibration_expiration_date' => null]);

        $expiredRqs = $this->rqs($tenant, $base, 'RQS-EXPIRED', '2026-06-14');
        $this->rqs($tenant, $base, 'RQS-31-DAYS', '2026-07-16');
        $this->rqs($tenant, $base, 'RQS-30-DAYS', '2026-07-15');
        $todayRqs = $this->rqs($tenant, $base, 'RQS-TODAY', '2026-06-15');
        $deletedRqs = $this->rqs($tenant, $base, 'RQS-DELETED', '2026-06-01');
        $deletedRqs->delete();

        $expiredEquipment = $this->equipment($tenant, 'Equipamento Vencido', 'EQ-EXP', '2026-06-14');
        $this->equipment($tenant, 'Equipamento 31 dias', 'EQ-31', '2026-07-16');
        $this->equipment($tenant, 'Equipamento Sem Validade', 'EQ-NULL', null);
        $this->equipment($tenant, 'Equipamento 30 dias', 'EQ-30', '2026-07-15');
        $todayEquipment = $this->equipment($tenant, 'Equipamento Hoje', 'EQ-TODAY', '2026-06-15');
        $deletedEquipment = $this->equipment($tenant, 'Equipamento Deletado', 'EQ-DEL', '2026-06-02');
        $deletedEquipment->delete();

        // Outro tenant com vencimentos não deve aparecer no resumo do tenant A.
        [$tenantB] = $this->tenantAndToken();
        $baseB = $this->baseRegisters($tenantB);
        $this->rqs($tenantB, $baseB, 'RQS-OTHER', '2026-06-01');
        $this->equipment($tenantB, 'Equipamento Outro Tenant', 'EQ-OTHER', '2026-06-10');

        $response = $this->asToken($token)->getJson('/api/dashboard/summary');

        $response->assertOk()
            ->assertJsonPath('data.counts.rqs', 4)
            ->assertJsonPath('data.counts.equipments', 6)
            ->assertJsonPath('data.expirations.rqs.expiring_soon', 2)
            ->assertJsonPath('data.expirations.rqs.expired', 1)
            ->assertJsonCount(2, 'data.expirations.rqs.expiring_soon_items')
            ->assertJsonPath('data.expirations.rqs.expiring_soon_items.0.id', $todayRqs->id)
            ->assertJsonPath('data.expirations.rqs.expiring_soon_items.0.code', 'RQS-TODAY')
            ->assertJsonPath('data.expirations.rqs.expiring_soon_items.0.welder_name', $base['welder']->name)
            ->assertJsonPath('data.expirations.rqs.expiring_soon_items.0.expiration_date', '2026-06-15')
            ->assertJsonPath('data.expirations.rqs.expiring_soon_items.0.days_remaining', 0)
            ->assertJsonPath('data.expirations.rqs.expiring_soon_items.0.status', RqsStatus::Active->value)
            ->assertJsonPath('data.expirations.rqs.expiring_soon_items.1.code', 'RQS-30-DAYS')
            ->assertJsonPath('data.expirations.rqs.expiring_soon_items.1.days_remaining', 30)
            ->assertJsonCount(1, 'data.expirations.rqs.expired_items')
            ->assertJsonPath('data.expirations.rqs.expired_items.0.id', $expiredRqs->id)
            ->assertJsonPath('data.expirations.rqs.expired_items.0.code', 'RQS-EXPIRED')
            ->assertJsonPath('data.expirations.rqs.expired_items.0.expiration_date', '2026-06-14')
            ->assertJsonPath('data.expirations.rqs.expired_items.0.days_remaining', -1)
            ->assertJsonPath('data.expirations.equipments.expiring_soon', 2)
            ->assertJsonPath('data.expirations.equipments.expired', 1)
            ->assertJsonCount(2, 'data.expirations.equipments.expiring_soon_items')
            ->assertJsonPath('data.expirations.equipments.expiring_soon_items.0.id', $todayEquipment->id)
            ->assertJsonPath('data.expirations.equipments.expiring_soon_items.0.name', 'Equipamento Hoje')
            ->assertJsonPath('data.expirations.equipments.expiring_soon_items.0.serial_number', 'EQ-TODAY')
            ->assertJsonPath(
                'data.expirations.equipments.expiring_soon_items.0.calibration_expiration_date',
                '2026-06-15',
            )
            ->assertJsonPath('data.expirations.equipments.expiring_soon_items.0.days_remaining', 0)
            ->assertJsonPath('data.expirations.equipments.expiring_soon_items.1.serial_number', 'EQ-30')
            ->assertJsonPath('data.expirations.equipments.expiring_soon_items.1.days_remaining', 30)
            ->assertJsonCount(1, 'data.expirations.equipments.expired_items')
            ->assertJsonPath('data.expirations.equipments.expired_items.0.id', $expiredEquipment->id)
            ->assertJsonPath('data.expirations.equipments.expired_items.0.serial_number', 'EQ-EXP')
            ->assertJsonPath('data.expirations.equipments.expired_items.0.days_remaining', -1);
    }

    public function test_expiration_window_includes_inspector_certificates_with_the_shared_criteria(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-06-15 12:00:00', 'UTC'));

        [$tenant, $token] = $this->tenantAndToken();
        $base = $this->baseRegisters($tenant);
        $base['inspector']->update(['expiration_date' => '2027-01-01']);

        $expiredInspector = $this->inspector($tenant, 'Inspetor Vencido', 'SNQC-EXP', '2026-06-14');
        $this->inspector($tenant, 'Inspetor 31 dias', 'SNQC-31', '2026-07-16');
        $todayInspector = $this->inspector($tenant, 'Inspetor Hoje', 'SNQC-TODAY', '2026-06-15');
        $deletedInspector = $this->inspector($tenant, 'Inspetor Deletado', 'SNQC-DEL', '2026-06-01');
        $deletedInspector->delete();

        [$tenantB] = $this->tenantAndToken();
        $baseB = $this->baseRegisters($tenantB);
        $baseB['inspector']->update(['expiration_date' => '2026-06-10']);

        $response = $this->asToken($token)->getJson('/api/dashboard/summary');

        $response->assertOk()
            ->assertJsonPath('data.expirations.inspectors.expiring_soon', 1)
            ->assertJsonPath('data.expirations.inspectors.expired', 1)
            ->assertJsonCount(1, 'data.expirations.inspectors.expiring_soon_items')
            ->assertJsonPath('data.expirations.inspectors.expiring_soon_items.0.id', $todayInspector->id)
            ->assertJsonPath('data.expirations.inspectors.expiring_soon_items.0.name', 'Inspetor Hoje')
            ->assertJsonPath('data.expirations.inspectors.expiring_soon_items.0.registration_code', 'SNQC-TODAY')
            ->assertJsonPath(
                'data.expirations.inspectors.expiring_soon_items.0.certification_level',
                $todayInspector->certification_level->value,
            )
            ->assertJsonPath('data.expirations.inspectors.expiring_soon_items.0.expiration_date', '2026-06-15')
            ->assertJsonPath('data.expirations.inspectors.expiring_soon_items.0.days_remaining', 0)
            ->assertJsonCount(1, 'data.expirations.inspectors.expired_items')
            ->assertJsonPath('data.expirations.inspectors.expired_items.0.id', $expiredInspector->id)
            ->assertJsonPath('data.expirations.inspectors.expired_items.0.name', 'Inspetor Vencido')
            ->assertJsonPath('data.expirations.inspectors.expired_items.0.expiration_date', '2026-06-14')
            ->assertJsonPath('data.expirations.inspectors.expired_items.0.days_remaining', -1);
    }

    public function test_expiration_items_are_limited_to_five_records_per_list_in_ascending_order(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-06-15 00:00:00', 'UTC'));

        [$tenant, $token] = $this->tenantAndToken();
        $base = $this->baseRegisters($tenant);

        // Criadas fora de ordem para validar a ordenação por data de vencimento.
        foreach ([6, 1, 5, 2, 4, 3] as $offset) {
            $this->rqs(
                $tenant,
                $base,
                sprintf('RQS-LIMIT-%d', $offset),
                Carbon::parse('2026-06-15')->addDays($offset)->toDateString(),
            );
            $this->equipment(
                $tenant,
                sprintf('Equipamento Limite %d', $offset),
                sprintf('EQ-LIMIT-%d', $offset),
                Carbon::parse('2026-06-15')->addDays($offset)->toDateString(),
            );
        }

        $response = $this->asToken($token)->getJson('/api/dashboard/summary');

        $response->assertOk()
            ->assertJsonPath('data.expirations.rqs.expiring_soon', 6)
            ->assertJsonCount(5, 'data.expirations.rqs.expiring_soon_items')
            ->assertJsonPath('data.expirations.rqs.expiring_soon_items.0.code', 'RQS-LIMIT-1')
            ->assertJsonPath('data.expirations.rqs.expiring_soon_items.4.code', 'RQS-LIMIT-5')
            ->assertJsonPath('data.expirations.equipments.expiring_soon', 6)
            ->assertJsonCount(5, 'data.expirations.equipments.expiring_soon_items')
            ->assertJsonPath('data.expirations.equipments.expiring_soon_items.0.serial_number', 'EQ-LIMIT-1')
            ->assertJsonPath('data.expirations.equipments.expiring_soon_items.4.serial_number', 'EQ-LIMIT-5');
    }

    private function asToken(string $token): static
    {
        Auth::forgetGuards();

        return $this->withToken($token);
    }

    /**
     * @return array{0: Tenant, 1: string}
     */
    private function tenantAndToken(UserRole $role = UserRole::Admin): array
    {
        $tenant = Tenant::factory()->create();
        $user = User::factory()->for($tenant)->create(['role' => $role]);

        return [$tenant, $user->createToken('dashboard-test')->plainTextToken];
    }

    /**
     * @return array{
     *     company: Company,
     *     project: Project,
     *     welder: Welder,
     *     inspector: Inspector,
     *     equipment: Equipment,
     *     consumable: Consumable,
     *     rqps: Rqps,
     *     eps: Eps
     * }
     */
    private function baseRegisters(Tenant $tenant): array
    {
        $company = Company::factory()->create(['tenant_id' => $tenant->id]);
        $project = Project::factory()->create([
            'tenant_id' => $tenant->id,
            'company_id' => $company->id,
        ]);
        $welder = Welder::factory()->create(['tenant_id' => $tenant->id]);
        $inspector = Inspector::factory()->create(['tenant_id' => $tenant->id]);
        $equipment = Equipment::factory()->create([
            'tenant_id' => $tenant->id,
            'calibration_expiration_date' => null,
        ]);
        $consumable = Consumable::factory()->create(['tenant_id' => $tenant->id]);
        $rqps = Rqps::factory()->create(['tenant_id' => $tenant->id]);
        $eps = Eps::factory()->create([
            'tenant_id' => $tenant->id,
            'rqps_id' => $rqps->id,
        ]);

        return compact(
            'company',
            'project',
            'welder',
            'inspector',
            'equipment',
            'consumable',
            'rqps',
            'eps',
        );
    }

    private function rqs(Tenant $tenant, array $base, string $code, string $expirationDate): Rqs
    {
        return Rqs::factory()->create([
            'tenant_id' => $tenant->id,
            'welder_id' => $base['welder']->id,
            'code' => $code,
            'issue_date' => '2025-01-01',
            'expiration_date' => $expirationDate,
            'status' => RqsStatus::Active,
        ]);
    }

    private function inspector(
        Tenant $tenant,
        string $name,
        string $registrationCode,
        string $expirationDate,
    ): Inspector {
        return Inspector::factory()->create([
            'tenant_id' => $tenant->id,
            'name' => $name,
            'registration_code' => $registrationCode,
            'expiration_date' => $expirationDate,
        ]);
    }

    private function equipment(
        Tenant $tenant,
        string $name,
        string $serialNumber,
        ?string $calibrationExpirationDate,
    ): Equipment {
        return Equipment::factory()->create([
            'tenant_id' => $tenant->id,
            'name' => $name,
            'serial_number' => $serialNumber,
            'calibration_expiration_date' => $calibrationExpirationDate,
        ]);
    }

    /**
     * @param  array<string, mixed>  $base
     * @param  array<string, mixed>  $attributes
     */
    private function joint(Tenant $tenant, array $base, array $attributes = []): Joint
    {
        return Joint::factory()->create([
            'tenant_id' => $tenant->id,
            'project_id' => $base['project']->id,
            'welder_id' => $base['welder']->id,
            'eps_id' => $base['eps']->id,
            'consumable_id' => $base['consumable']->id,
            'equipment_id' => $base['equipment']->id,
            ...$attributes,
        ]);
    }

    /**
     * @param  array<string, mixed>  $base
     * @param  array<string, mixed>  $attributes
     */
    private function inspection(
        Tenant $tenant,
        array $base,
        Joint $joint,
        array $attributes = [],
    ): Inspection {
        return Inspection::factory()->create([
            'tenant_id' => $tenant->id,
            'joint_id' => $joint->id,
            'inspector_id' => $base['inspector']->id,
            'type' => InspectionType::Vt,
            ...$attributes,
        ]);
    }

    /**
     * @return list<string>
     */
    private function moduleKeys(): array
    {
        return [
            'companies',
            'projects',
            'welders',
            'rqs',
            'inspectors',
            'equipments',
            'consumables',
            'rqps',
            'eps',
            'ieis',
            'joints',
            'inspections',
        ];
    }
}
