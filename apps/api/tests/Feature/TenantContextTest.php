<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Services\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;
use Tests\TestCase;

class TenantContextTest extends TestCase
{
    use RefreshDatabase;

    public function test_set_id_and_clear_manage_current_tenant(): void
    {
        $context = app(TenantContext::class);
        $tenantId = (string) Str::uuid();

        $this->assertNull($context->id());

        $context->set($tenantId);

        $this->assertSame($tenantId, $context->id());

        $context->clear();

        $this->assertNull($context->id());
    }

    public function test_run_uses_a_transaction_and_restores_previous_context(): void
    {
        $context = app(TenantContext::class);
        $previousTenant = (string) Str::uuid();
        $innerTenant = (string) Str::uuid();
        $context->set($previousTenant);

        $result = $context->run($innerTenant, function (TenantContext $active) use ($innerTenant): string {
            $this->assertSame($active, app(TenantContext::class));
            $this->assertSame($innerTenant, $active->id());
            $this->assertGreaterThanOrEqual(1, DB::transactionLevel());

            return 'ok';
        });

        $this->assertSame('ok', $result);
        $this->assertSame($previousTenant, $context->id());
    }

    public function test_run_clears_context_when_there_was_no_previous_tenant(): void
    {
        $context = app(TenantContext::class);
        $tenantId = (string) Str::uuid();

        $context->run($tenantId, function (TenantContext $active) use ($tenantId): void {
            $this->assertSame($tenantId, $active->id());
        });

        $this->assertNull($context->id());
    }

    public function test_run_restores_context_when_callback_throws(): void
    {
        $context = app(TenantContext::class);
        $previousTenant = (string) Str::uuid();
        $innerTenant = (string) Str::uuid();
        $context->set($previousTenant);

        try {
            $context->run($innerTenant, function (): never {
                throw new RuntimeException('falha simulada');
            });
            $this->fail('A exceção do callback deveria ter sido propagada.');
        } catch (RuntimeException $exception) {
            $this->assertSame('falha simulada', $exception->getMessage());
        }

        $this->assertSame($previousTenant, $context->id());
    }

    public function test_run_nests_contexts_restoring_the_outer_tenant(): void
    {
        $context = app(TenantContext::class);
        $outerTenant = (string) Str::uuid();
        $innerTenant = (string) Str::uuid();

        $context->run($outerTenant, function () use ($context, $outerTenant, $innerTenant): void {
            $context->run($innerTenant, function (TenantContext $active) use ($innerTenant): void {
                $this->assertSame($innerTenant, $active->id());
            });

            $this->assertSame($outerTenant, $context->id());
        });

        $this->assertNull($context->id());
    }

    public function test_run_applies_local_postgres_setting_inside_transaction(): void
    {
        if (DB::connection()->getDriverName() !== 'pgsql') {
            $this->markTestSkipped('set_config() só existe no PostgreSQL; os testes padrão usam SQLite.');
        }

        $context = app(TenantContext::class);
        $tenantId = (string) Str::uuid();

        $this->assertNull($this->currentSetting());

        $context->run($tenantId, function () use ($tenantId): void {
            $this->assertSame($tenantId, $this->currentSetting());
        });

        $this->assertNull($this->currentSetting());
    }

    private function currentSetting(): ?string
    {
        $value = DB::selectOne(
            "select nullif(current_setting('app.current_tenant_id', true), '') as tenant_id"
        )->tenant_id;

        return $value;
    }
}
