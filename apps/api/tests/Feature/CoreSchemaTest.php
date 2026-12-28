<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\AuditAction;
use App\Enums\UserRole;
use App\Models\AuditLog;
use App\Models\Tenant;
use App\Models\TenantModuleSetting;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class CoreSchemaTest extends TestCase
{
    use RefreshDatabase;

    public function test_tenants_use_uuid_and_expected_defaults(): void
    {
        $tenant = Tenant::create(['name' => 'Acme Soldas']);

        $this->assertTrue(Str::isUuid($tenant->id));
        $this->assertFalse($tenant->incrementing);

        $tenant->refresh();

        $this->assertSame('mvp', $tenant->plan);
        $this->assertSame(1073741824, $tenant->storage_limit_bytes);
        $this->assertSame(0, $tenant->storage_used_bytes);
        $this->assertNotNull($tenant->created_at);
        $this->assertNotNull($tenant->updated_at);
    }

    public function test_users_belong_to_tenant_and_cast_role_password_and_active_flag(): void
    {
        $tenant = Tenant::factory()->create();

        $user = User::create([
            'tenant_id' => $tenant->id,
            'name' => 'Ana Inspetora',
            'email' => 'ana@example.com',
            'password' => 'plain-password',
            'role' => UserRole::Inspector,
        ]);

        $this->assertTrue(Str::isUuid($user->id));
        $this->assertFalse($user->incrementing);

        $user->refresh();

        $this->assertSame(UserRole::Inspector, $user->role);
        $this->assertTrue($user->is_active);
        $this->assertNotSame('plain-password', $user->password);
        $this->assertTrue(password_verify('plain-password', $user->password));
        $this->assertTrue($user->tenant->is($tenant));
        $this->assertTrue($tenant->users()->first()?->is($user));
        $this->assertArrayNotHasKey('password', $user->toArray());
    }

    public function test_users_enforce_role_check_constraint(): void
    {
        $tenant = Tenant::factory()->create();

        $this->expectException(QueryException::class);

        DB::table('users')->insert([
            'id' => (string) Str::uuid(),
            'tenant_id' => $tenant->id,
            'name' => 'Invalid Role',
            'email' => 'invalid@example.com',
            'password' => 'hash',
            'role' => 'owner',
        ]);
    }

    public function test_tenant_module_settings_default_and_array_cast_on_composite_primary_key(): void
    {
        $tenant = Tenant::factory()->create();

        $operational = TenantModuleSetting::create([
            'tenant_id' => $tenant->id,
            'module_key' => 'operational',
            'hidden_columns' => ['registration_code', 'notes'],
        ]);

        $companies = TenantModuleSetting::create([
            'tenant_id' => $tenant->id,
            'module_key' => 'companies',
        ]);

        $operational->refresh();
        $companies->refresh();

        $this->assertTrue($operational->is_enabled);
        $this->assertSame(['registration_code', 'notes'], $operational->hidden_columns);
        $this->assertSame([], $companies->hidden_columns);
        $this->assertNotNull($operational->updated_at);
        $this->assertTrue($operational->tenant->is($tenant));
        $this->assertCount(2, $tenant->moduleSettings()->get());

        $operational->hidden_columns = ['notes'];
        $operational->save();

        $this->assertSame(['notes'], $operational->fresh()->hidden_columns);
        $this->assertSame([], $companies->fresh()->hidden_columns);

        $operational->delete();

        $this->assertDatabaseMissing('tenant_module_settings', [
            'tenant_id' => $tenant->id,
            'module_key' => 'operational',
        ]);
        $this->assertDatabaseHas('tenant_module_settings', [
            'tenant_id' => $tenant->id,
            'module_key' => 'companies',
        ]);
    }

    public function test_audit_log_casts_action_and_diff_and_links_tenant_and_user(): void
    {
        $tenant = Tenant::factory()->create();
        $user = User::factory()->for($tenant)->create();

        $log = AuditLog::create([
            'tenant_id' => $tenant->id,
            'user_id' => $user->id,
            'entity_type' => 'operational',
            'entity_id' => (string) Str::uuid(),
            'action' => AuditAction::Update,
            'diff' => ['before' => ['name' => 'Old'], 'after' => ['name' => 'New']],
        ]);

        $log->refresh();

        $this->assertIsInt($log->id);
        $this->assertSame(AuditAction::Update, $log->action);
        $this->assertSame(['before' => ['name' => 'Old'], 'after' => ['name' => 'New']], $log->diff);
        $this->assertNotNull($log->created_at);
        $this->assertNull($log->getAttribute('updated_at'));
        $this->assertTrue($log->tenant->is($tenant));
        $this->assertTrue($log->user?->is($user));
        $this->assertCount(1, $tenant->auditLogs()->get());
        $this->assertCount(1, $user->auditLogs()->get());
    }

    public function test_deleting_tenant_cascades_users_settings_and_audit_logs(): void
    {
        $tenant = Tenant::factory()->create();
        $user = User::factory()->for($tenant)->create();

        TenantModuleSetting::factory()->for($tenant)->create();
        AuditLog::create([
            'tenant_id' => $tenant->id,
            'user_id' => $user->id,
            'entity_type' => 'operational',
            'action' => AuditAction::Job,
        ]);

        $tenant->delete();

        $this->assertDatabaseCount('tenants', 0);
        $this->assertDatabaseCount('users', 0);
        $this->assertDatabaseCount('tenant_module_settings', 0);
        $this->assertDatabaseCount('audit_log', 0);
    }
}
