<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\AuditAction;
use App\Models\AuditLog;
use App\Models\Tenant;
use App\Models\User;
use App\Services\AuditService;
use App\Services\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use LogicException;
use Tests\TestCase;

class AuditServiceTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        app(TenantContext::class)->clear();

        parent::tearDown();
    }

    public function test_record_persists_audit_log_with_current_tenant_user_action_and_diff(): void
    {
        $tenant = Tenant::factory()->create();
        $user = User::factory()->for($tenant)->create();
        $context = app(TenantContext::class);

        $context->set($tenant->id);
        $this->actingAs($user);

        $entityId = (string) Str::uuid();
        $diff = [
            'before' => ['name' => 'Antigo'],
            'after' => ['name' => 'Novo'],
        ];

        $log = app(AuditService::class)->record('welder', $entityId, AuditAction::Update, $diff);

        $this->assertTrue($log->exists);
        $this->assertSame($tenant->id, $log->tenant_id);
        $this->assertSame($user->id, $log->user_id);
        $this->assertSame('welder', $log->entity_type);
        $this->assertSame($entityId, $log->entity_id);
        $this->assertSame(AuditAction::Update, $log->action);
        $this->assertSame($diff, $log->diff);

        $this->assertDatabaseHas('audit_log', [
            'id' => $log->id,
            'tenant_id' => $tenant->id,
            'user_id' => $user->id,
            'entity_type' => 'welder',
            'entity_id' => $entityId,
            'action' => 'update',
        ]);
    }

    public function test_record_accepts_string_action_and_records_job_without_authenticated_user(): void
    {
        $tenant = Tenant::factory()->create();
        $context = app(TenantContext::class);

        $log = $context->run($tenant->id, function (): AuditLog {
            return app(AuditService::class)->record(
                'rqs',
                null,
                'job',
                ['meta' => ['expired' => 3]]
            );
        });

        $this->assertSame($tenant->id, $log->tenant_id);
        $this->assertNull($log->user_id);
        $this->assertNull($log->entity_id);
        $this->assertSame(AuditAction::Job, $log->action);
        $this->assertSame(['meta' => ['expired' => 3]], $log->diff);
    }

    public function test_record_requires_an_active_tenant_context(): void
    {
        app(TenantContext::class)->clear();

        $this->expectException(LogicException::class);

        app(AuditService::class)->record('welder', (string) Str::uuid(), AuditAction::Create);
    }
}
