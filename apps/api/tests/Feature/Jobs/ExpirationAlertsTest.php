<?php

declare(strict_types=1);

namespace Tests\Feature\Jobs;

use App\Enums\AuditAction;
use App\Enums\EquipmentStatus;
use App\Enums\InspectorCertificationLevel;
use App\Enums\InspectorStatus;
use App\Enums\RqsStatus;
use App\Models\AuditLog;
use App\Models\Equipment;
use App\Models\Inspector;
use App\Models\Rqs;
use App\Models\Tenant;
use App\Models\Welder;
use App\Services\ExpirationAlertService;
use App\Services\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

class ExpirationAlertsTest extends TestCase
{
    use RefreshDatabase;

    private const SECRET = 'test-cron-secret';

    protected function setUp(): void
    {
        parent::setUp();

        config()->set('expiration_alerts.secret', self::SECRET);
        config()->set('expiration_alerts.window_days', 30);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        app(TenantContext::class)->clear();

        parent::tearDown();
    }

    public function test_endpoint_rejects_missing_invalid_or_unconfigured_secret(): void
    {
        $this->postJson('/api/jobs/expiration-alerts')
            ->assertUnauthorized()
            ->assertJsonPath('error.code', 'UNAUTHENTICATED');

        $this->postJson('/api/jobs/expiration-alerts', [], ['x-cron-secret' => 'wrong'])
            ->assertUnauthorized()
            ->assertJsonPath('error.code', 'UNAUTHENTICATED');

        $this->postJson('/api/jobs/expiration-alerts', [], ['Authorization' => 'Bearer wrong'])
            ->assertUnauthorized()
            ->assertJsonPath('error.code', 'UNAUTHENTICATED');

        config()->set('expiration_alerts.secret', '');

        $this->postJson('/api/jobs/expiration-alerts', [], ['x-cron-secret' => ''])
            ->assertUnauthorized()
            ->assertJsonPath('error.code', 'UNAUTHENTICATED');
    }

    public function test_endpoint_returns_summary_with_expired_and_expiring_records_per_module(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-06-15 12:00:00', 'UTC'));

        $tenantA = Tenant::factory()->create();
        $welderA = Welder::factory()->create(['tenant_id' => $tenantA->id]);

        $expiredRqs = $this->rqs($tenantA, $welderA, 'RQS-EXPIRED', '2026-06-14');
        $todayRqs = $this->rqs($tenantA, $welderA, 'RQS-TODAY', '2026-06-15');
        $this->rqs($tenantA, $welderA, 'RQS-30-DAYS', '2026-07-15');
        $this->rqs($tenantA, $welderA, 'RQS-31-DAYS', '2026-07-16');
        $deletedRqs = $this->rqs($tenantA, $welderA, 'RQS-DELETED', '2026-06-01');
        $deletedRqs->delete();

        $expiredInspector = $this->inspector($tenantA, 'Inspetor Vencido', 'SNQC-001', '2026-06-10');
        $expiringInspector = $this->inspector($tenantA, 'Inspetor Próximo', 'SNQC-002', '2026-06-25');
        $this->inspector($tenantA, 'Inspetor Longe', 'SNQC-003', '2026-08-01');

        $expiredEquipment = $this->equipment($tenantA, 'Equipamento Vencido', 'EQ-EXP', '2026-06-01');
        $expiringEquipment = $this->equipment($tenantA, 'Equipamento Próximo', 'EQ-NEXT', '2026-07-15');
        $this->equipment($tenantA, 'Equipamento Nulo', 'EQ-NULL', null);

        // Outro tenant também é processado, mas com seus próprios alertas/auditoria.
        $tenantB = Tenant::factory()->create();
        $welderB = Welder::factory()->create(['tenant_id' => $tenantB->id]);
        $this->rqs($tenantB, $welderB, 'RQS-OTHER', '2026-06-01');

        $response = $this->postJson(
            '/api/jobs/expiration-alerts',
            [],
            ['x-cron-secret' => self::SECRET],
        );

        $response->assertOk()
            ->assertJsonStructure([
                'checkedAt',
                'windowDays',
                'tenantsProcessed',
                'alerts' => [
                    '*' => [
                        'id',
                        'tenant_id',
                        'module',
                        'bucket',
                        'expiration_date',
                        'days_remaining',
                        'status',
                    ],
                ],
            ])
            ->assertJsonPath('windowDays', 30)
            ->assertJsonPath('tenantsProcessed', 2)
            ->assertJsonPath('checkedAt', '2026-06-15T12:00:00+00:00');

        $alerts = $response->json('alerts');
        $this->assertIsArray($alerts);
        // tenant A: 3 RQS + 2 inspetores + 2 equipamentos = 7; tenant B: 1 RQS = 1.
        $this->assertCount(8, $alerts);

        $tenantAAlerts = array_values(array_filter(
            $alerts,
            static fn (array $alert): bool => $alert['tenant_id'] === $tenantA->id,
        ));

        $this->assertCount(7, $tenantAAlerts);

        $expiredRqsAlert = $this->pick($tenantAAlerts, 'id', $expiredRqs->id)[0];
        $this->assertSame('rqs', $expiredRqsAlert['module']);
        $this->assertSame(ExpirationAlertService::BUCKET_EXPIRED, $expiredRqsAlert['bucket']);
        $this->assertSame('2026-06-14', $expiredRqsAlert['expiration_date']);
        $this->assertSame(-1, $expiredRqsAlert['days_remaining']);
        $this->assertSame('RQS-EXPIRED', $expiredRqsAlert['code']);

        $this->assertSame('expiring_soon', $this->pick($tenantAAlerts, 'id', $todayRqs->id)[0]['bucket']);
        $this->assertSame(0, $this->pick($tenantAAlerts, 'id', $todayRqs->id)[0]['days_remaining']);

        $inspectorAlert = $this->pick($tenantAAlerts, 'id', $expiringInspector->id)[0];
        $this->assertSame('inspectors', $inspectorAlert['module']);
        $this->assertSame('Inspetor Próximo', $inspectorAlert['name']);
        $this->assertSame('SNQC-002', $inspectorAlert['registration_code']);
        $this->assertSame(10, $inspectorAlert['days_remaining']);
        $this->assertSame(
            InspectorCertificationLevel::Level2->value,
            $inspectorAlert['certification_level'],
        );

        $expiredInspectorAlert = $this->pick($tenantAAlerts, 'id', $expiredInspector->id)[0];
        $this->assertSame('expired', $expiredInspectorAlert['bucket']);
        $this->assertSame(-5, $expiredInspectorAlert['days_remaining']);

        $equipmentAlert = $this->pick($tenantAAlerts, 'id', $expiringEquipment->id)[0];
        $this->assertSame('equipments', $equipmentAlert['module']);
        $this->assertSame('EQ-NEXT', $equipmentAlert['serial_number']);
        $this->assertSame('2026-07-15', $equipmentAlert['calibration_expiration_date']);
        $this->assertSame(30, $equipmentAlert['days_remaining']);

        $expiredEquipmentAlert = $this->pick($tenantAAlerts, 'id', $expiredEquipment->id)[0];
        $this->assertSame('expired', $expiredEquipmentAlert['bucket']);
        $this->assertSame(-14, $expiredEquipmentAlert['days_remaining']);

        // Auditoria por tenant, sem registrar registros deletados/fora da janela.
        $logs = AuditLog::query()
            ->where('entity_type', 'job')
            ->where('action', AuditAction::Job->value)
            ->orderBy('tenant_id')
            ->get();

        $this->assertCount(2, $logs);
        $this->assertNull($logs->firstWhere('tenant_id', $tenantA->id)?->entity_id);
        $this->assertNull($logs->firstWhere('tenant_id', $tenantA->id)?->user_id);

        $diffA = $logs->firstWhere('tenant_id', $tenantA->id)?->diff;
        $this->assertIsArray($diffA);
        $this->assertSame('expiration_alerts', $diffA['job']);
        $this->assertSame(30, $diffA['window_days']);
        $this->assertSame(7, $diffA['counts']['total']);
        $this->assertSame(3, $diffA['counts']['expired']);
        $this->assertSame(4, $diffA['counts']['expiring_soon']);
        $this->assertSame(
            ['expired' => 1, 'expiring_soon' => 2, 'total' => 3],
            $diffA['counts']['by_module']['rqs'],
        );
        $this->assertSame(
            ['expired' => 1, 'expiring_soon' => 1, 'total' => 2],
            $diffA['counts']['by_module']['inspectors'],
        );
        $this->assertSame(
            ['expired' => 1, 'expiring_soon' => 1, 'total' => 2],
            $diffA['counts']['by_module']['equipments'],
        );

        $diffB = $logs->firstWhere('tenant_id', $tenantB->id)?->diff;
        $this->assertIsArray($diffB);
        $this->assertSame(1, $diffB['counts']['total']);
        $this->assertSame(1, $diffB['counts']['by_module']['rqs']['expired']);
        $this->assertCount(1, $diffB['alerts']);
        $this->assertSame($tenantB->id, $diffB['alerts'][0]['tenant_id']);
    }

    public function test_endpoint_accepts_the_secret_as_bearer_token(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-06-15 00:00:00', 'UTC'));

        $response = $this->postJson(
            '/api/jobs/expiration-alerts',
            [],
            ['Authorization' => 'Bearer '.self::SECRET],
        );

        $response->assertOk()
            ->assertJsonPath('tenantsProcessed', 0)
            ->assertJsonPath('alerts', []);
    }

    public function test_window_is_configurable_and_boundaries_are_inclusive(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-06-15 10:00:00', 'UTC'));
        config()->set('expiration_alerts.window_days', 10);

        $tenant = Tenant::factory()->create();
        $welder = Welder::factory()->create(['tenant_id' => $tenant->id]);

        $this->rqs($tenant, $welder, 'RQS-10-DAYS', '2026-06-25');
        $this->rqs($tenant, $welder, 'RQS-11-DAYS', '2026-06-26');
        $this->inspector($tenant, 'Inspetor 10 dias', 'SNQC-010', '2026-06-25');
        $this->inspector($tenant, 'Inspetor 11 dias', 'SNQC-011', '2026-06-26');

        $response = $this->postJson(
            '/api/jobs/expiration-alerts',
            [],
            ['x-cron-secret' => self::SECRET],
        );

        $response->assertOk()
            ->assertJsonPath('windowDays', 10);

        $alerts = $response->json('alerts');
        $this->assertIsArray($alerts);
        $this->assertCount(2, $alerts);
        $this->assertEqualsCanonicalizing(
            ['RQS-10-DAYS', 'Inspetor 10 dias'],
            array_map(
                static fn (array $alert): string => $alert['code'] ?? $alert['name'],
                $alerts,
            ),
        );
    }

    public function test_repeated_execution_is_idempotent_for_alerts_and_audits_each_run(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-06-15 08:00:00', 'UTC'));

        $tenant = Tenant::factory()->create();
        $welder = Welder::factory()->create(['tenant_id' => $tenant->id]);
        $this->rqs($tenant, $welder, 'RQS-ONCE', '2026-06-20');

        $first = $this->postJson(
            '/api/jobs/expiration-alerts',
            [],
            ['x-cron-secret' => self::SECRET],
        )->assertOk()->json();

        $second = $this->postJson(
            '/api/jobs/expiration-alerts',
            [],
            ['x-cron-secret' => self::SECRET],
        )->assertOk()->json();

        $this->assertSame($first['alerts'], $second['alerts']);
        $this->assertCount(1, $first['alerts']);
        $this->assertDatabaseCount('rqs', 1);
        $this->assertSame(
            2,
            AuditLog::query()
                ->where('tenant_id', $tenant->id)
                ->where('entity_type', 'job')
                ->where('action', AuditAction::Job->value)
                ->count(),
        );
    }

    public function test_artisan_command_supports_json_output(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-06-15 09:00:00', 'UTC'));

        $tenant = Tenant::factory()->create();
        $this->rqs(
            $tenant,
            Welder::factory()->create(['tenant_id' => $tenant->id]),
            'RQS-JSON',
            '2026-06-20',
        );

        $exitCode = Artisan::call('werp:expiration-alerts', ['--json' => true, '--days' => 5]);

        $this->assertSame(0, $exitCode);

        $decoded = json_decode(trim(Artisan::output()), true, 512, JSON_THROW_ON_ERROR);

        $this->assertSame(5, $decoded['windowDays']);
        $this->assertSame(1, $decoded['tenantsProcessed']);
        $this->assertSame('RQS-JSON', $decoded['alerts'][0]['code']);
    }

    public function test_artisan_command_reuses_the_service_and_records_audit(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-06-15 09:00:00', 'UTC'));

        $tenant = Tenant::factory()->create();
        $this->inspector($tenant, 'Inspetor Comando', 'SNQC-CMD', '2026-07-01');

        $this->artisan('werp:expiration-alerts')
            ->expectsOutputToContain('Alertas de vencimento executados.')
            ->expectsOutputToContain('Tenants processados: 1')
            ->expectsOutputToContain('Alertas gerados: 1')
            ->assertExitCode(0);

        $log = AuditLog::query()
            ->where('tenant_id', $tenant->id)
            ->where('entity_type', 'job')
            ->where('action', AuditAction::Job->value)
            ->first();

        $this->assertNotNull($log);
        $this->assertSame(1, $log->diff['counts']['total']);
        $this->assertSame(1, $log->diff['counts']['by_module']['inspectors']['expiring_soon']);

        $this->artisan('werp:expiration-alerts', ['--days' => 5])
            ->expectsOutputToContain('Alertas gerados: 0')
            ->assertExitCode(0);

        $this->artisan('werp:expiration-alerts', ['--days' => 'abc'])
            ->expectsOutputToContain('--days')
            ->assertExitCode(1);
    }

    private function rqs(
        Tenant $tenant,
        Welder $welder,
        string $code,
        string $expirationDate,
        RqsStatus $status = RqsStatus::Active,
    ): Rqs {
        return Rqs::factory()->create([
            'tenant_id' => $tenant->id,
            'welder_id' => $welder->id,
            'code' => $code,
            'issue_date' => '2025-01-01',
            'expiration_date' => $expirationDate,
            'status' => $status,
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
            'certification_level' => InspectorCertificationLevel::Level2,
            'expiration_date' => $expirationDate,
            'status' => InspectorStatus::Active,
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
            'last_calibration_date' => '2025-06-01',
            'calibration_expiration_date' => $calibrationExpirationDate,
            'status' => EquipmentStatus::Active,
        ]);
    }

    /**
     * @param  list<array<string, mixed>>  $alerts
     * @return list<array<string, mixed>>
     */
    private function pick(array $alerts, string $key, string $value): array
    {
        return array_values(array_filter(
            $alerts,
            static fn (array $alert): bool => ($alert[$key] ?? null) === $value,
        ));
    }
}
