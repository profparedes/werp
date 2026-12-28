<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\ConsumableStatus;
use App\Enums\DocumentStatus;
use App\Enums\EquipmentStatus;
use App\Enums\InspectorCertificationLevel;
use App\Enums\InspectorStatus;
use App\Enums\ProjectStatus;
use App\Enums\RqsStatus;
use App\Enums\UserRole;
use App\Models\Consumable;
use App\Models\Equipment;
use App\Models\Inspector;
use App\Models\Project;
use App\Models\Rqps;
use App\Models\Rqs;
use App\Models\Tenant;
use App\Models\TenantModuleSetting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Tests\TestCase;

class TimelineApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config()->set('timeline.window_days', 90);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        Auth::forgetGuards();

        parent::tearDown();
    }

    public function test_timeline_requires_authentication(): void
    {
        $this->getJson('/api/timeline')
            ->assertUnauthorized()
            ->assertJsonPath('error.code', 'UNAUTHENTICATED');
    }

    public function test_viewer_gets_valid_envelope_with_zeroed_summary_when_tenant_is_empty(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-06-15 12:00:00', 'UTC'));

        [, $token] = $this->tenantAndToken(UserRole::Viewer);

        $response = $this->asToken($token)->getJson('/api/timeline');

        $response->assertOk()
            ->assertJsonStructure([
                'data' => [
                    'generated_at',
                    'today',
                    'window_days',
                    'filters' => ['module', 'bucket'],
                    'summary' => [
                        'overdue',
                        'today',
                        'upcoming',
                        'total',
                        'by_module',
                    ],
                    'items',
                ],
            ])
            ->assertJsonPath('data.generated_at', '2026-06-15T12:00:00+00:00')
            ->assertJsonPath('data.today', '2026-06-15')
            ->assertJsonPath('data.window_days', 90)
            ->assertJsonPath('data.filters', ['module' => null, 'bucket' => null])
            ->assertJsonPath('data.summary.overdue', 0)
            ->assertJsonPath('data.summary.today', 0)
            ->assertJsonPath('data.summary.upcoming', 0)
            ->assertJsonPath('data.summary.total', 0)
            ->assertJsonPath('data.items', []);

        $emptyModuleCounters = [
            'overdue' => 0,
            'today' => 0,
            'upcoming' => 0,
            'total' => 0,
        ];

        $this->assertSame(
            [
                'projects' => $emptyModuleCounters,
                'rqs' => $emptyModuleCounters,
                'inspectors' => $emptyModuleCounters,
                'equipments' => $emptyModuleCounters,
                'consumables' => $emptyModuleCounters,
                'rqps' => $emptyModuleCounters,
            ],
            $response->json('data.summary.by_module'),
        );
    }

    public function test_timeline_consolidates_all_six_sources_with_fields_labels_and_subtitles(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-06-15 12:00:00', 'UTC'));

        [$tenant, $token] = $this->tenantAndToken();

        $project = $this->project($tenant, 'OS-001', '2026-06-20', 'Projeto Alfa', ProjectStatus::Planned);
        $rqs = $this->rqs($tenant, 'RQS-2026-001', '2026-06-14', 'João da Silva', 'SIN-001');
        $rqps = $this->rqps($tenant, 'RQPS-2026-001', '2026-07-01', 'Procedimento de soldagem');
        $inspector = $this->inspector($tenant, 'Inspetor Alfa', '2026-06-15', 'SNQC-001');
        $inspectorWithoutRegistration = $this->inspector($tenant, 'Inspetor Beta', '2026-06-16', null);
        $equipment = $this->equipment($tenant, 'Máquina de Solda TIG', '2026-06-13', 'EQ-001');
        $consumableWithBatch = $this->consumable($tenant, 'Eletrodo E7018', '2026-06-25', 'LOTE-001', 'CERT-001');
        $consumableWithCertificate = $this->consumable($tenant, 'Arame MIG ER70S-6', '2026-06-26', null, 'CERT-002');

        $response = $this->asToken($token)->getJson('/api/timeline');

        $response->assertOk();
        $items = collect($response->json('data.items'));
        $this->assertCount(8, $items);

        $projectItem = $items->firstWhere('id', $project->id);
        $this->assertSame([
            'id' => $project->id,
            'module_key' => 'projects',
            'module_label' => 'Projetos / OS',
            'title' => 'OS-001',
            'subtitle' => 'Projeto Alfa',
            'date' => '2026-06-20',
            'date_field' => 'end_date',
            'date_label' => 'Previsão de término',
            'days_remaining' => 5,
            'bucket' => 'upcoming',
            'status' => ProjectStatus::Planned->value,
        ], $projectItem);

        $rqsItem = $items->firstWhere('id', $rqs->id);
        $this->assertSame('RQS', $rqsItem['module_label']);
        $this->assertSame('RQS-2026-001', $rqsItem['title']);
        $this->assertSame('João da Silva (SIN-001)', $rqsItem['subtitle']);
        $this->assertSame('2026-06-14', $rqsItem['date']);
        $this->assertSame('expiration_date', $rqsItem['date_field']);
        $this->assertSame('Data de validade', $rqsItem['date_label']);
        $this->assertSame(-1, $rqsItem['days_remaining']);
        $this->assertSame('overdue', $rqsItem['bucket']);
        $this->assertSame(RqsStatus::Active->value, $rqsItem['status']);

        $rqpsItem = $items->firstWhere('id', $rqps->id);
        $this->assertSame('RQPS', $rqpsItem['module_label']);
        $this->assertSame('RQPS-2026-001', $rqpsItem['title']);
        $this->assertSame('Procedimento de soldagem', $rqpsItem['subtitle']);
        $this->assertSame('2026-07-01', $rqpsItem['date']);
        $this->assertSame('expiration_date', $rqpsItem['date_field']);
        $this->assertSame('Data de validade', $rqpsItem['date_label']);
        $this->assertSame(16, $rqpsItem['days_remaining']);
        $this->assertSame('upcoming', $rqpsItem['bucket']);
        $this->assertSame(DocumentStatus::Active->value, $rqpsItem['status']);

        $inspectorItem = $items->firstWhere('id', $inspector->id);
        $this->assertSame('Inspetores', $inspectorItem['module_label']);
        $this->assertSame('Inspetor Alfa', $inspectorItem['title']);
        $this->assertSame('SNQC-001', $inspectorItem['subtitle']);
        $this->assertSame('2026-06-15', $inspectorItem['date']);
        $this->assertSame('Data de validade', $inspectorItem['date_label']);
        $this->assertSame(0, $inspectorItem['days_remaining']);
        $this->assertSame('today', $inspectorItem['bucket']);
        $this->assertSame(InspectorStatus::Active->value, $inspectorItem['status']);

        $certificationOnlyItem = $items->firstWhere('id', $inspectorWithoutRegistration->id);
        $this->assertSame('Nível II', $certificationOnlyItem['subtitle']);

        $equipmentItem = $items->firstWhere('id', $equipment->id);
        $this->assertSame('Equipamentos', $equipmentItem['module_label']);
        $this->assertSame('Máquina de Solda TIG', $equipmentItem['title']);
        $this->assertSame('EQ-001', $equipmentItem['subtitle']);
        $this->assertSame('2026-06-13', $equipmentItem['date']);
        $this->assertSame('calibration_expiration_date', $equipmentItem['date_field']);
        $this->assertSame('Validade da calibração', $equipmentItem['date_label']);
        $this->assertSame(-2, $equipmentItem['days_remaining']);
        $this->assertSame(EquipmentStatus::Active->value, $equipmentItem['status']);

        $batchItem = $items->firstWhere('id', $consumableWithBatch->id);
        $this->assertSame('Consumíveis', $batchItem['module_label']);
        $this->assertSame('Eletrodo E7018', $batchItem['title']);
        $this->assertSame('LOTE-001', $batchItem['subtitle']);
        $this->assertSame('2026-06-25', $batchItem['date']);
        $this->assertSame('expiration_date', $batchItem['date_field']);
        $this->assertSame('Data de validade', $batchItem['date_label']);
        $this->assertSame(10, $batchItem['days_remaining']);
        $this->assertSame(ConsumableStatus::Available->value, $batchItem['status']);

        $certificateItem = $items->firstWhere('id', $consumableWithCertificate->id);
        $this->assertSame('CERT-002', $certificateItem['subtitle']);

        $this->assertSame(
            ['projects', 'rqs', 'inspectors', 'equipments', 'consumables', 'rqps'],
            $items->pluck('module_key')->unique()->sortBy(
                static fn (string $key): int => array_search($key, [
                    'projects',
                    'rqs',
                    'inspectors',
                    'equipments',
                    'consumables',
                    'rqps',
                ], true),
            )->values()->all(),
        );
    }

    public function test_timeline_isolates_tenants_and_ignores_soft_deleted_and_null_dates(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-06-15 12:00:00', 'UTC'));

        [$tenantA, $tokenA] = $this->tenantAndToken();
        [$tenantB, $tokenB] = $this->tenantAndToken();

        $rqsA = $this->rqs($tenantA, 'RQS-A', '2026-06-20');
        $deletedRqs = $this->rqs($tenantA, 'RQS-DELETED', '2026-06-20');
        $deletedRqs->delete();
        $this->project($tenantA, 'OS-NO-DATE', null, 'Projeto sem data');
        $this->equipment($tenantA, 'Equipamento sem validade', null, 'EQ-NULL');
        $this->consumable($tenantA, 'Consumível sem validade', null, 'LOTE-NULL', 'CERT-NULL');
        $this->rqps($tenantA, 'RQPS-NO-DATE', null, 'RQPS sem data');

        $rqsB = $this->rqs($tenantB, 'RQS-B', '2026-06-20');

        $responseA = $this->asToken($tokenA)->getJson('/api/timeline');

        $responseA->assertOk()
            ->assertJsonCount(1, 'data.items')
            ->assertJsonPath('data.items.0.id', $rqsA->id)
            ->assertJsonPath('data.items.0.title', 'RQS-A');

        $responseB = $this->asToken($tokenB)->getJson('/api/timeline');

        $responseB->assertOk()
            ->assertJsonCount(1, 'data.items')
            ->assertJsonPath('data.items.0.id', $rqsB->id)
            ->assertJsonPath('data.items.0.title', 'RQS-B');
    }

    public function test_timeline_excludes_completed_and_cancelled_projects(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-06-15 12:00:00', 'UTC'));

        [$tenant, $token] = $this->tenantAndToken();

        $this->project($tenant, 'OS-PLANNED', '2026-06-20', 'Planejado', ProjectStatus::Planned);
        $this->project($tenant, 'OS-IN-PROGRESS', '2026-06-20', 'Andamento', ProjectStatus::InProgress);
        $this->project($tenant, 'OS-ON-HOLD', '2026-06-20', 'Paralisado', ProjectStatus::OnHold);
        $this->project($tenant, 'OS-COMPLETED', '2026-06-20', 'Concluído', ProjectStatus::Completed);
        $this->project($tenant, 'OS-CANCELLED', '2026-06-20', 'Cancelado', ProjectStatus::Cancelled);

        $response = $this->asToken($token)->getJson('/api/timeline');

        $response->assertOk()
            ->assertJsonCount(3, 'data.items')
            ->assertJsonPath('data.summary.total', 3)
            ->assertJsonPath('data.summary.overdue', 0)
            ->assertJsonPath('data.summary.today', 0)
            ->assertJsonPath('data.summary.upcoming', 3);

        $titles = collect($response->json('data.items'))->pluck('title')->all();
        $this->assertSame(
            ['OS-IN-PROGRESS', 'OS-ON-HOLD', 'OS-PLANNED'],
            $titles,
        );
    }

    public function test_timeline_classifies_bucket_boundaries_and_computes_days_remaining(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-06-15 12:00:00', 'UTC'));

        [$tenant, $token] = $this->tenantAndToken();
        $oldDate = '2025-01-01';

        $old = $this->rqs($tenant, 'RQS-OLD', $oldDate);
        $yesterday = $this->rqs($tenant, 'RQS-YESTERDAY', '2026-06-14');
        $today = $this->rqs($tenant, 'RQS-TODAY', '2026-06-15');
        $windowLimit = $this->rqs($tenant, 'RQS-LIMIT', '2026-09-13');
        $this->rqs($tenant, 'RQS-BEYOND', '2026-09-14');

        $response = $this->asToken($token)->getJson('/api/timeline');

        $response->assertOk()
            ->assertJsonCount(4, 'data.items')
            ->assertJsonPath('data.summary.overdue', 2)
            ->assertJsonPath('data.summary.today', 1)
            ->assertJsonPath('data.summary.upcoming', 1)
            ->assertJsonPath('data.summary.total', 4)
            ->assertJsonPath('data.items.0.id', $yesterday->id)
            ->assertJsonPath('data.items.0.bucket', 'overdue')
            ->assertJsonPath('data.items.0.days_remaining', -1)
            ->assertJsonPath('data.items.1.id', $old->id)
            ->assertJsonPath('data.items.1.bucket', 'overdue')
            ->assertJsonPath('data.items.1.days_remaining', -530)
            ->assertJsonPath('data.items.2.id', $today->id)
            ->assertJsonPath('data.items.2.bucket', 'today')
            ->assertJsonPath('data.items.2.days_remaining', 0)
            ->assertJsonPath('data.items.3.id', $windowLimit->id)
            ->assertJsonPath('data.items.3.bucket', 'upcoming')
            ->assertJsonPath('data.items.3.days_remaining', 90);
    }

    public function test_timeline_sorts_by_bucket_date_module_title_case_insensitive_and_id(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-06-15 12:00:00', 'UTC'));

        [$tenant, $token] = $this->tenantAndToken();

        $this->rqs($tenant, 'RQS-OLD', '2026-06-10');
        $this->rqs($tenant, 'RQS-YESTERDAY', '2026-06-14');
        $this->project($tenant, 'OS-YESTERDAY', '2026-06-14', 'Projeto Ontem');

        $this->project($tenant, 'OS-TODAY', '2026-06-15', 'Projeto Hoje');
        $this->rqs($tenant, 'RQS-B', '2026-06-15');
        $this->rqs($tenant, 'rqs-a', '2026-06-15');

        $this->project($tenant, 'OS-UP-2', '2026-06-20', 'Projeto Próximo');
        $this->rqs($tenant, 'RQS-UP-1', '2026-06-16');

        $response = $this->asToken($token)->getJson('/api/timeline');

        $response->assertOk();
        $titles = collect($response->json('data.items'))->pluck('title')->all();

        $this->assertSame(
            [
                'OS-YESTERDAY',
                'RQS-YESTERDAY',
                'RQS-OLD',
                'OS-TODAY',
                'rqs-a',
                'RQS-B',
                'RQS-UP-1',
                'OS-UP-2',
            ],
            $titles,
        );
    }

    public function test_filters_apply_only_to_items_while_summary_and_by_module_reflect_all_eligible_items(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-06-15 12:00:00', 'UTC'));

        [$tenant, $token] = $this->tenantAndToken();

        $this->project($tenant, 'OS-OVERDUE', '2026-06-14', 'Projeto Vencido');
        $rqsOverdue = $this->rqs($tenant, 'RQS-OVERDUE', '2026-06-10');
        $rqsToday = $this->rqs($tenant, 'RQS-TODAY', '2026-06-15');
        $rqsUpcoming = $this->rqs($tenant, 'RQS-UPCOMING', '2026-06-20');
        $equipment = $this->equipment($tenant, 'Equipamento Próximo', '2026-06-18', 'EQ-NEXT');
        $this->inspector($tenant, 'Inspetor Próximo', '2026-06-25', 'SNQC-NEXT');

        $filtered = $this->asToken($token)->getJson('/api/timeline?module=rqs&bucket=overdue');

        $filtered->assertOk()
            ->assertJsonPath('data.filters', ['module' => 'rqs', 'bucket' => 'overdue'])
            ->assertJsonCount(1, 'data.items')
            ->assertJsonPath('data.items.0.id', $rqsOverdue->id)
            ->assertJsonPath('data.summary.overdue', 2)
            ->assertJsonPath('data.summary.today', 1)
            ->assertJsonPath('data.summary.upcoming', 3)
            ->assertJsonPath('data.summary.total', 6)
            ->assertJsonPath('data.summary.by_module.projects', [
                'overdue' => 1,
                'today' => 0,
                'upcoming' => 0,
                'total' => 1,
            ])
            ->assertJsonPath('data.summary.by_module.rqs', [
                'overdue' => 1,
                'today' => 1,
                'upcoming' => 1,
                'total' => 3,
            ])
            ->assertJsonPath('data.summary.by_module.inspectors', [
                'overdue' => 0,
                'today' => 0,
                'upcoming' => 1,
                'total' => 1,
            ])
            ->assertJsonPath('data.summary.by_module.equipments', [
                'overdue' => 0,
                'today' => 0,
                'upcoming' => 1,
                'total' => 1,
            ])
            ->assertJsonPath('data.summary.by_module.consumables', [
                'overdue' => 0,
                'today' => 0,
                'upcoming' => 0,
                'total' => 0,
            ])
            ->assertJsonPath('data.summary.by_module.rqps', [
                'overdue' => 0,
                'today' => 0,
                'upcoming' => 0,
                'total' => 0,
            ]);

        $this->asToken($token)
            ->getJson('/api/timeline?module=rqs')
            ->assertOk()
            ->assertJsonPath('data.filters', ['module' => 'rqs', 'bucket' => null])
            ->assertJsonCount(3, 'data.items')
            ->assertJsonPath('data.items.0.id', $rqsOverdue->id)
            ->assertJsonPath('data.items.1.id', $rqsToday->id)
            ->assertJsonPath('data.items.2.id', $rqsUpcoming->id)
            ->assertJsonPath('data.summary.total', 6);

        $this->asToken($token)
            ->getJson('/api/timeline?bucket=upcoming')
            ->assertOk()
            ->assertJsonPath('data.filters', ['module' => null, 'bucket' => 'upcoming'])
            ->assertJsonCount(3, 'data.items')
            ->assertJsonPath('data.items.0.id', $equipment->id)
            ->assertJsonPath('data.items.1.id', $rqsUpcoming->id)
            ->assertJsonPath('data.summary.total', 6);
    }

    public function test_invalid_filter_values_return_422_validation_envelope(): void
    {
        [$tenant, $token] = $this->tenantAndToken();

        $this->asToken($token)
            ->getJson('/api/timeline?module=companies')
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'VALIDATION_ERROR')
            ->assertJsonPath('error.message', 'Os dados informados são inválidos.')
            ->assertJsonStructure([
                'error' => [
                    'code',
                    'message',
                    'details' => ['module'],
                ],
            ]);

        $this->asToken($token)
            ->getJson('/api/timeline?bucket=expired')
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'VALIDATION_ERROR')
            ->assertJsonPath('error.message', 'Os dados informados são inválidos.')
            ->assertJsonStructure([
                'error' => [
                    'code',
                    'message',
                    'details' => ['bucket'],
                ],
            ]);
    }

    public function test_disabled_source_modules_are_excluded_from_items_and_by_module(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-06-15 12:00:00', 'UTC'));

        [$tenant, $token] = $this->tenantAndToken();

        $rqs = $this->rqs($tenant, 'RQS-DISABLED', '2026-06-20');
        $equipment = $this->equipment($tenant, 'Equipamento Ativo', '2026-06-20', 'EQ-ACTIVE');

        TenantModuleSetting::factory()->create([
            'tenant_id' => $tenant->id,
            'module_key' => 'rqs',
            'is_enabled' => false,
        ]);

        $response = $this->asToken($token)->getJson('/api/timeline');

        $response->assertOk()
            ->assertJsonCount(1, 'data.items')
            ->assertJsonPath('data.items.0.id', $equipment->id)
            ->assertJsonPath('data.summary.total', 1)
            ->assertJsonPath('data.summary.upcoming', 1);

        $byModule = $response->json('data.summary.by_module');
        $this->assertIsArray($byModule);
        $this->assertArrayNotHasKey('rqs', $byModule);
        $this->assertSame(
            ['projects', 'inspectors', 'equipments', 'consumables', 'rqps'],
            array_keys($byModule),
        );
        $this->assertSame(1, $byModule['equipments']['upcoming']);
        $this->assertNotContains($rqs->id, collect($response->json('data.items'))->pluck('id')->all());

        foreach (['projects', 'inspectors', 'equipments', 'consumables', 'rqps'] as $moduleKey) {
            TenantModuleSetting::factory()->create([
                'tenant_id' => $tenant->id,
                'module_key' => $moduleKey,
                'is_enabled' => false,
            ]);
        }

        $this->asToken($token)
            ->getJson('/api/timeline')
            ->assertOk()
            ->assertJsonPath('data.items', [])
            ->assertJsonPath('data.summary.overdue', 0)
            ->assertJsonPath('data.summary.today', 0)
            ->assertJsonPath('data.summary.upcoming', 0)
            ->assertJsonPath('data.summary.total', 0)
            ->assertJsonPath('data.summary.by_module', []);
    }

    public function test_window_days_configuration_controls_upcoming_limit_and_falls_back_when_invalid(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-06-15 12:00:00', 'UTC'));

        [$tenant, $token] = $this->tenantAndToken();

        $limit = $this->rqs($tenant, 'RQS-7-DAYS', '2026-06-22');
        $this->rqs($tenant, 'RQS-8-DAYS', '2026-06-23');

        config()->set('timeline.window_days', 7);

        $this->asToken($token)
            ->getJson('/api/timeline')
            ->assertOk()
            ->assertJsonPath('data.window_days', 7)
            ->assertJsonCount(1, 'data.items')
            ->assertJsonPath('data.items.0.id', $limit->id)
            ->assertJsonPath('data.items.0.days_remaining', 7);

        $yesterday = $this->rqs($tenant, 'RQS-YESTERDAY', '2026-06-14');
        $today = $this->rqs($tenant, 'RQS-TODAY', '2026-06-15');
        config()->set('timeline.window_days', 0);

        $this->asToken($token)
            ->getJson('/api/timeline')
            ->assertOk()
            ->assertJsonPath('data.window_days', 0)
            ->assertJsonCount(2, 'data.items')
            ->assertJsonPath('data.items.0.id', $yesterday->id)
            ->assertJsonPath('data.items.1.id', $today->id);

        foreach (['abc', '1.5', '-5', '', null, true] as $invalidWindow) {
            config()->set('timeline.window_days', $invalidWindow);

            $this->asToken($token)
                ->getJson('/api/timeline')
                ->assertOk()
                ->assertJsonPath('data.window_days', 90);
        }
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

        return [$tenant, $user->createToken('timeline-test')->plainTextToken];
    }

    private function project(
        Tenant $tenant,
        string $code,
        ?string $endDate,
        string $name = 'Projeto',
        ProjectStatus $status = ProjectStatus::InProgress,
    ): Project {
        return Project::factory()->create([
            'tenant_id' => $tenant->id,
            'company_id' => null,
            'code' => $code,
            'name' => $name,
            'status' => $status,
            'start_date' => '2025-01-01',
            'end_date' => $endDate,
        ]);
    }

    private function rqs(
        Tenant $tenant,
        string $code,
        string $expirationDate,
        string $welderName = 'Soldador Teste',
        string $sinete = 'SIN-TESTE',
    ): Rqs {
        return Rqs::factory()->create([
            'tenant_id' => $tenant->id,
            'welder_name' => $welderName,
            'sinete' => $sinete,
            'code' => $code,
            'issue_date' => '2025-01-01',
            'expiration_date' => $expirationDate,
            'status' => RqsStatus::Active,
        ]);
    }

    private function rqps(
        Tenant $tenant,
        string $code,
        ?string $expirationDate,
        string $title,
    ): Rqps {
        return Rqps::factory()->create([
            'tenant_id' => $tenant->id,
            'code' => $code,
            'title' => $title,
            'issue_date' => '2025-01-01',
            'expiration_date' => $expirationDate,
            'status' => DocumentStatus::Active,
        ]);
    }

    private function inspector(
        Tenant $tenant,
        string $name,
        string $expirationDate,
        ?string $registrationCode,
    ): Inspector {
        return Inspector::factory()->create([
            'tenant_id' => $tenant->id,
            'name' => $name,
            'certification_level' => InspectorCertificationLevel::Level2,
            'registration_code' => $registrationCode,
            'expiration_date' => $expirationDate,
            'status' => InspectorStatus::Active,
        ]);
    }

    private function equipment(
        Tenant $tenant,
        string $name,
        ?string $calibrationExpirationDate,
        string $serialNumber,
    ): Equipment {
        return Equipment::factory()->create([
            'tenant_id' => $tenant->id,
            'name' => $name,
            'serial_number' => $serialNumber,
            'calibration_expiration_date' => $calibrationExpirationDate,
            'status' => EquipmentStatus::Active,
        ]);
    }

    private function consumable(
        Tenant $tenant,
        string $name,
        ?string $expirationDate,
        ?string $batchNumber,
        ?string $certificateNumber,
    ): Consumable {
        return Consumable::factory()->create([
            'tenant_id' => $tenant->id,
            'name' => $name,
            'batch_number' => $batchNumber,
            'certificate_number' => $certificateNumber,
            'expiration_date' => $expirationDate,
            'status' => ConsumableStatus::Available,
        ]);
    }
}
