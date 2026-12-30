<?php

declare(strict_types=1);

namespace Tests\Feature\Settings;

use App\Enums\UserRole;
use App\Models\AuditLog;
use App\Models\Tenant;
use App\Models\TenantModuleSetting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Tests\TestCase;

class ModuleSettingsTest extends TestCase
{
    use RefreshDatabase;

    public function test_settings_endpoints_require_authentication(): void
    {
        $this->getJson('/api/settings/modules')
            ->assertUnauthorized()
            ->assertJsonPath('error.code', 'UNAUTHENTICATED');

        $this->putJson('/api/settings/modules/companies', ['is_enabled' => false])
            ->assertUnauthorized()
            ->assertJsonPath('error.code', 'UNAUTHENTICATED');

        $this->putJson('/api/settings/modules', [
            'modules' => [['module_key' => 'companies', 'is_enabled' => false]],
        ])
            ->assertUnauthorized()
            ->assertJsonPath('error.code', 'UNAUTHENTICATED');
    }

    public function test_get_settings_modules_returns_all_12_modules_with_effective_defaults(): void
    {
        $user = User::factory()->create(['role' => UserRole::Engineer]);
        $token = $user->createToken('settings-get')->plainTextToken;

        $response = $this->withToken($token)->getJson('/api/settings/modules');

        $response->assertOk()
            ->assertJsonCount(12, 'data')
            ->assertJsonPath('data.0.key', 'companies')
            ->assertJsonPath('data.0.is_enabled', true)
            ->assertJsonPath('data.0.hidden_columns', [])
            ->assertJsonPath('data.2.key', 'operational')
            ->assertJsonPath('data.2.is_enabled', true)
            ->assertJsonPath('data.2.hidden_columns', [])
            ->assertJsonPath('data.11.key', 'inspections')
            ->assertJsonStructure([
                'data' => [
                    '*' => [
                        'key',
                        'label',
                        'singular_label',
                        'description',
                        'icon',
                        'api_endpoint',
                        'files_folder',
                        'sortable_columns',
                        'filterable_columns',
                        'columns' => [
                            '*' => [
                                'key',
                                'label',
                                'type',
                                'required',
                                'hideable',
                                'options',
                                'reference_module',
                                'default_hidden',
                            ],
                        ],
                        'is_enabled',
                        'hidden_columns',
                    ],
                ],
            ]);

        foreach ($response->json('data') as $module) {
            $this->assertTrue($module['is_enabled']);
            $this->assertSame([], $module['hidden_columns']);
        }

        $this->assertDatabaseCount('tenant_module_settings', 0);
    }

    public function test_rqs_and_joints_settings_expose_identity_and_rqs_reference_metadata(): void
    {
        $admin = User::factory()->create(['role' => UserRole::Admin]);
        $token = $admin->createToken('settings-rqs-joints')->plainTextToken;

        $response = $this->withToken($token)->getJson('/api/settings/modules');
        $response->assertOk();

        $modules = collect($response->json('data'))->keyBy('key');
        $operational = $modules['operational'];
        $rqs = $modules['rqs'];
        $joints = $modules['joints'];

        $operationalColumns = collect($operational['columns'])->keyBy('key');
        $this->assertSame(
            ['name', 'function', 'registration_code', 'status', 'notes'],
            $operationalColumns->keys()->all(),
        );
        $this->assertSame('Operacional', $operational['label']);
        $this->assertSame('Operacional', $operational['singular_label']);
        $this->assertSame('Operacional', $operational['files_folder']);
        $this->assertSame('operational', $operational['api_endpoint']);
        $this->assertTrue($operationalColumns['name']['required']);
        $this->assertTrue($operationalColumns['function']['required']);
        $this->assertSame('Status', $operationalColumns['status']['label']);
        $this->assertSame(['status'], $operational['filterable_columns']);
        $this->assertContains('function', $operational['sortable_columns']);

        $rqsColumns = collect($rqs['columns'])->keyBy('key');
        $this->assertSame(['welder_name', 'sinete'], $rqsColumns->keys()->take(2)->all());
        $this->assertSame('Nome do soldador', $rqsColumns['welder_name']['label']);
        $this->assertSame('Sinete', $rqsColumns['sinete']['label']);
        $this->assertTrue($rqsColumns['welder_name']['required']);
        $this->assertTrue($rqsColumns['sinete']['required']);
        $this->assertSame(['status', 'process', 'standard', 'position'], $rqs['filterable_columns']);
        $this->assertContains('welder_name', $rqs['sortable_columns']);
        $this->assertContains('sinete', $rqs['sortable_columns']);

        $jointColumns = collect($joints['columns'])->keyBy('key');
        $this->assertSame('RQS / Soldador', $jointColumns['rqs_id']['label']);
        $this->assertSame('reference', $jointColumns['rqs_id']['type']);
        $this->assertSame('rqs', $jointColumns['rqs_id']['reference_module']);
        $this->assertTrue($jointColumns['rqs_id']['required']);
        $this->assertContains('rqs_id', $joints['sortable_columns']);
        $this->assertContains('rqs_id', $joints['filterable_columns']);

        foreach ([['operational', 'name'], ['operational', 'function'], ['rqs', 'welder_name'], ['rqs', 'sinete'], ['joints', 'rqs_id']] as [$moduleKey, $column]) {
            $invalid = $this->withToken($token)->putJson("/api/settings/modules/{$moduleKey}", [
                'hidden_columns' => [$column],
            ]);
            $invalid->assertUnprocessable()->assertJsonPath('error.code', 'VALIDATION_ERROR');
        }

        $this->assertDatabaseCount('tenant_module_settings', 0);
        $this->assertDatabaseCount('audit_log', 0);
    }

    public function test_get_settings_modules_merges_the_tenant_configuration(): void
    {
        $tenant = Tenant::factory()->create();
        $admin = User::factory()->for($tenant)->create(['role' => UserRole::Admin]);

        TenantModuleSetting::query()->create([
            'tenant_id' => $tenant->id,
            'module_key' => 'companies',
            'is_enabled' => false,
            'hidden_columns' => ['email', 'phone'],
        ]);

        $token = $admin->createToken('settings-get-merged')->plainTextToken;

        $this->withToken($token)
            ->getJson('/api/settings/modules')
            ->assertOk()
            ->assertJsonCount(12, 'data')
            ->assertJsonPath('data.0.key', 'companies')
            ->assertJsonPath('data.0.is_enabled', false)
            ->assertJsonPath('data.0.hidden_columns', ['email', 'phone'])
            ->assertJsonPath('data.1.key', 'projects')
            ->assertJsonPath('data.1.is_enabled', true)
            ->assertJsonPath('data.1.hidden_columns', []);
    }

    public function test_get_settings_modules_isolates_tenants(): void
    {
        $tenantA = Tenant::factory()->create();
        $adminA = User::factory()->for($tenantA)->create(['role' => UserRole::Admin]);
        $tenantB = Tenant::factory()->create();
        $adminB = User::factory()->for($tenantB)->create(['role' => UserRole::Admin]);

        TenantModuleSetting::query()->create([
            'tenant_id' => $tenantA->id,
            'module_key' => 'companies',
            'is_enabled' => false,
            'hidden_columns' => ['email'],
        ]);
        TenantModuleSetting::query()->create([
            'tenant_id' => $tenantB->id,
            'module_key' => 'operational',
            'is_enabled' => false,
            'hidden_columns' => ['notes'],
        ]);

        $this->withToken($adminA->createToken('tenant-a')->plainTextToken)
            ->getJson('/api/settings/modules')
            ->assertOk()
            ->assertJsonPath('data.0.key', 'companies')
            ->assertJsonPath('data.0.is_enabled', false)
            ->assertJsonPath('data.0.hidden_columns', ['email'])
            ->assertJsonPath('data.2.key', 'operational')
            ->assertJsonPath('data.2.is_enabled', true)
            ->assertJsonPath('data.2.hidden_columns', []);

        Auth::forgetGuards();

        $this->withToken($adminB->createToken('tenant-b')->plainTextToken)
            ->getJson('/api/settings/modules')
            ->assertOk()
            ->assertJsonPath('data.0.key', 'companies')
            ->assertJsonPath('data.0.is_enabled', true)
            ->assertJsonPath('data.0.hidden_columns', [])
            ->assertJsonPath('data.2.key', 'operational')
            ->assertJsonPath('data.2.is_enabled', false)
            ->assertJsonPath('data.2.hidden_columns', ['notes']);
    }

    public function test_settings_catalog_and_validation_support_english_and_portuguese(): void
    {
        $admin = User::factory()->create(['role' => UserRole::Admin]);
        $token = $admin->createToken('settings-localized')->plainTextToken;

        $english = $this->withToken($token)
            ->withHeader('Accept-Language', 'en')
            ->getJson('/api/settings/modules');

        $english->assertOk()
            ->assertJsonCount(12, 'data')
            ->assertJsonPath('data.0.key', 'companies')
            ->assertJsonPath('data.0.label', 'Companies')
            ->assertJsonPath('data.0.singular_label', 'Company')
            ->assertJsonPath('data.0.files_folder', 'Empresas')
            ->assertJsonPath('data.0.columns.0.key', 'type')
            ->assertJsonPath('data.0.columns.0.label', 'Type')
            ->assertJsonPath('data.0.columns.0.options.0.value', 'customer')
            ->assertJsonPath('data.0.columns.0.options.0.label', 'Customer')
            ->assertJsonPath('data.2.label', 'Operational')
            ->assertJsonPath('data.2.singular_label', 'Operational')
            ->assertJsonPath('data.2.files_folder', 'Operacional');

        $portuguese = $this->withToken($token)
            ->withHeader('Accept-Language', 'pt-BR')
            ->getJson('/api/settings/modules');

        $portuguese->assertOk()
            ->assertJsonCount(12, 'data')
            ->assertJsonPath('data.0.key', 'companies')
            ->assertJsonPath('data.0.label', 'Empresas')
            ->assertJsonPath('data.0.singular_label', 'Empresa')
            ->assertJsonPath('data.0.columns.0.key', 'type')
            ->assertJsonPath('data.0.columns.0.label', 'Tipo')
            ->assertJsonPath('data.0.columns.0.options.0.value', 'customer')
            ->assertJsonPath('data.0.columns.0.options.0.label', 'Cliente')
            ->assertJsonPath('data.2.label', 'Operacional');

        $updated = $this->withToken($token)
            ->withHeader('Accept-Language', 'en')
            ->putJson('/api/settings/modules/companies', [
                'is_enabled' => false,
            ]);

        $updated->assertOk()
            ->assertJsonPath('data.key', 'companies')
            ->assertJsonPath('data.label', 'Companies')
            ->assertJsonPath('data.columns.0.label', 'Type')
            ->assertJsonPath('data.columns.0.options.0.value', 'customer')
            ->assertJsonPath('data.columns.0.options.0.label', 'Customer');

        $invalid = $this->withToken($token)
            ->withHeader('Accept-Language', 'en')
            ->putJson('/api/settings/modules/companies', [
                'hidden_columns' => ['unknown_column'],
            ]);

        $invalid->assertUnprocessable()
            ->assertJsonPath('error.code', 'VALIDATION_ERROR')
            ->assertJsonPath('error.message', 'The provided data is invalid.');
        $this->assertSame(
            'The selected column does not exist in the module or cannot be hidden.',
            $invalid->json('error.details')['hidden_columns.0'][0] ?? null,
        );

        $invalidPortuguese = $this->withToken($token)
            ->withHeader('Accept-Language', 'pt-BR')
            ->putJson('/api/settings/modules/companies', [
                'hidden_columns' => ['unknown_column'],
            ]);

        $invalidPortuguese->assertUnprocessable()
            ->assertJsonPath('error.code', 'VALIDATION_ERROR')
            ->assertJsonPath('error.message', 'Os dados informados são inválidos.');
        $this->assertSame(
            'A coluna selecionada não existe no módulo ou não pode ser ocultada.',
            $invalidPortuguese->json('error.details')['hidden_columns.0'][0] ?? null,
        );
    }

    public function test_admin_can_update_a_module_setting_and_the_change_is_audited(): void
    {
        $tenant = Tenant::factory()->create();
        $admin = User::factory()->for($tenant)->create(['role' => UserRole::Admin]);
        $token = $admin->createToken('settings-update')->plainTextToken;

        $response = $this->withToken($token)->putJson('/api/settings/modules/companies', [
            'is_enabled' => false,
            'hidden_columns' => ['email', 'notes'],
        ]);

        $response->assertOk()
            ->assertJsonPath('data.key', 'companies')
            ->assertJsonPath('data.label', 'Empresas')
            ->assertJsonPath('data.is_enabled', false)
            ->assertJsonPath('data.hidden_columns', ['email', 'notes'])
            ->assertJsonStructure([
                'data' => [
                    'key',
                    'label',
                    'description',
                    'icon',
                    'columns',
                    'is_enabled',
                    'hidden_columns',
                ],
            ]);

        $setting = TenantModuleSetting::withoutGlobalScope('tenant')
            ->where('tenant_id', $tenant->id)
            ->where('module_key', 'companies')
            ->first();

        $this->assertNotNull($setting);
        $this->assertFalse($setting->is_enabled);
        $this->assertSame(['email', 'notes'], $setting->hidden_columns);

        $audit = AuditLog::withoutGlobalScope('tenant')->sole();
        $this->assertSame($tenant->id, $audit->tenant_id);
        $this->assertSame($admin->id, $audit->user_id);
        $this->assertSame('tenant_module_settings', $audit->entity_type);
        $this->assertNull($audit->entity_id);
        $this->assertSame('create', $audit->action->value);
        $this->assertSame([
            'module_key' => 'companies',
            'before' => ['is_enabled' => true, 'hidden_columns' => []],
            'after' => ['is_enabled' => false, 'hidden_columns' => ['email', 'notes']],
        ], $audit->diff);

        $this->withToken($token)
            ->getJson('/api/settings/modules')
            ->assertOk()
            ->assertJsonPath('data.0.key', 'companies')
            ->assertJsonPath('data.0.is_enabled', false)
            ->assertJsonPath('data.0.hidden_columns', ['email', 'notes']);
    }

    public function test_updating_only_is_enabled_preserves_hidden_columns_and_audits_update(): void
    {
        $tenant = Tenant::factory()->create();
        $admin = User::factory()->for($tenant)->create(['role' => UserRole::Admin]);
        $token = $admin->createToken('settings-update-2')->plainTextToken;

        $this->withToken($token)->putJson('/api/settings/modules/companies', [
            'hidden_columns' => ['email'],
        ])->assertOk()->assertJsonPath('data.is_enabled', true);

        $this->withToken($token)->putJson('/api/settings/modules/companies', [
            'is_enabled' => false,
        ])->assertOk()
            ->assertJsonPath('data.is_enabled', false)
            ->assertJsonPath('data.hidden_columns', ['email']);

        $setting = TenantModuleSetting::withoutGlobalScope('tenant')
            ->where('tenant_id', $tenant->id)
            ->where('module_key', 'companies')
            ->sole();

        $this->assertFalse($setting->is_enabled);
        $this->assertSame(['email'], $setting->hidden_columns);

        $audits = AuditLog::withoutGlobalScope('tenant')->orderBy('id')->get();
        $this->assertCount(2, $audits);
        $this->assertSame('create', $audits[0]->action->value);
        $this->assertSame('update', $audits[1]->action->value);
        $this->assertSame([
            'module_key' => 'companies',
            'before' => ['is_enabled' => true, 'hidden_columns' => ['email']],
            'after' => ['is_enabled' => false, 'hidden_columns' => ['email']],
        ], $audits[1]->diff);
    }

    public function test_update_rejects_required_or_unknown_columns_with_422(): void
    {
        $tenant = Tenant::factory()->create();
        $admin = User::factory()->for($tenant)->create(['role' => UserRole::Admin]);
        $token = $admin->createToken('settings-invalid')->plainTextToken;

        $requiredColumn = $this->withToken($token)->putJson('/api/settings/modules/operational', [
            'hidden_columns' => ['name'],
        ]);

        $requiredColumn->assertUnprocessable()
            ->assertJsonPath('error.code', 'VALIDATION_ERROR');
        $this->assertArrayHasKey('hidden_columns.0', $requiredColumn->json('error.details'));

        $unknownColumn = $this->withToken($token)->putJson('/api/settings/modules/operational', [
            'hidden_columns' => ['does_not_exist'],
        ]);

        $unknownColumn->assertUnprocessable()
            ->assertJsonPath('error.code', 'VALIDATION_ERROR');
        $this->assertArrayHasKey('hidden_columns.0', $unknownColumn->json('error.details'));

        $mixedColumns = $this->withToken($token)->putJson('/api/settings/modules/operational', [
            'is_enabled' => true,
            'hidden_columns' => ['notes', 'function'],
        ]);

        $mixedColumns->assertUnprocessable()
            ->assertJsonPath('error.code', 'VALIDATION_ERROR');
        $this->assertArrayHasKey('hidden_columns.1', $mixedColumns->json('error.details'));

        $this->assertDatabaseCount('tenant_module_settings', 0);
        $this->assertDatabaseCount('audit_log', 0);
    }

    public function test_update_rejects_an_unknown_module_key_with_422(): void
    {
        $admin = User::factory()->create(['role' => UserRole::Admin]);
        $token = $admin->createToken('settings-unknown-module')->plainTextToken;

        $response = $this->withToken($token)->putJson('/api/settings/modules/nope', [
            'is_enabled' => false,
        ]);

        $response->assertUnprocessable()
            ->assertJsonPath('error.code', 'VALIDATION_ERROR');
        $this->assertArrayHasKey('module_key', $response->json('error.details'));

        $this->assertDatabaseCount('tenant_module_settings', 0);
        $this->assertDatabaseCount('audit_log', 0);
    }

    public function test_update_requires_at_least_one_field_and_valid_types(): void
    {
        $admin = User::factory()->create(['role' => UserRole::Admin]);
        $token = $admin->createToken('settings-empty')->plainTextToken;

        $empty = $this->withToken($token)->putJson('/api/settings/modules/companies', []);

        $empty->assertUnprocessable()
            ->assertJsonPath('error.code', 'VALIDATION_ERROR');
        $this->assertArrayHasKey('is_enabled', $empty->json('error.details'));

        $this->withToken($token)->putJson('/api/settings/modules/companies', [
            'is_enabled' => 'maybe',
            'hidden_columns' => 'email',
        ])->assertUnprocessable()
            ->assertJsonPath('error.code', 'VALIDATION_ERROR');

        $this->assertDatabaseCount('tenant_module_settings', 0);
    }

    public function test_non_admin_users_cannot_update_module_settings(): void
    {
        foreach ([UserRole::Engineer, UserRole::Inspector, UserRole::Viewer] as $role) {
            $user = User::factory()->create(['role' => $role]);
            $token = $user->createToken('settings-forbidden-'.$role->value)->plainTextToken;

            $this->withToken($token)->putJson('/api/settings/modules/companies', [
                'is_enabled' => false,
            ])->assertForbidden()
                ->assertJson([
                    'error' => [
                        'code' => 'FORBIDDEN',
                        'message' => 'Acesso negado.',
                    ],
                ]);

            $this->withToken($token)->putJson('/api/settings/modules', [
                'modules' => [['module_key' => 'companies', 'is_enabled' => false]],
            ])->assertForbidden()
                ->assertJsonPath('error.code', 'FORBIDDEN');

            $this->withToken($token)->getJson('/api/settings/modules')
                ->assertOk()
                ->assertJsonCount(12, 'data');
        }

        $this->assertDatabaseCount('tenant_module_settings', 0);
        $this->assertDatabaseCount('audit_log', 0);
    }

    public function test_admin_can_batch_update_module_settings_with_audit(): void
    {
        $tenant = Tenant::factory()->create();
        $admin = User::factory()->for($tenant)->create(['role' => UserRole::Admin]);
        $token = $admin->createToken('settings-batch')->plainTextToken;

        $response = $this->withToken($token)->putJson('/api/settings/modules', [
            'modules' => [
                ['module_key' => 'companies', 'is_enabled' => false, 'hidden_columns' => ['phone']],
                ['module_key' => 'operational', 'is_enabled' => true, 'hidden_columns' => ['registration_code']],
            ],
        ]);

        $response->assertOk()->assertJsonCount(12, 'data');
        $modules = collect($response->json('data'))->keyBy('key');

        $this->assertFalse($modules['companies']['is_enabled']);
        $this->assertSame(['phone'], $modules['companies']['hidden_columns']);
        $this->assertTrue($modules['operational']['is_enabled']);
        $this->assertSame(['registration_code'], $modules['operational']['hidden_columns']);

        $this->assertDatabaseCount('tenant_module_settings', 2);

        $audits = AuditLog::withoutGlobalScope('tenant')->orderBy('id')->get();
        $this->assertCount(2, $audits);
        $this->assertSame('tenant_module_settings', $audits[0]->entity_type);
        $this->assertSame('companies', $audits[0]->diff['module_key']);
        $this->assertSame('operational', $audits[1]->diff['module_key']);
        $this->assertSame($admin->id, $audits[0]->user_id);

        $this->withToken($token)->putJson('/api/settings/modules', [
            'modules' => [
                ['module_key' => 'operational', 'is_enabled' => false],
            ],
        ])->assertOk()
            ->assertJsonPath('data.2.key', 'operational')
            ->assertJsonPath('data.2.is_enabled', false)
            ->assertJsonPath('data.2.hidden_columns', ['registration_code']);

        $setting = TenantModuleSetting::withoutGlobalScope('tenant')
            ->where('tenant_id', $tenant->id)
            ->where('module_key', 'operational')
            ->sole();
        $this->assertFalse($setting->is_enabled);
        $this->assertSame(['registration_code'], $setting->hidden_columns);
        $this->assertDatabaseCount('audit_log', 3);
        $this->assertSame('update', AuditLog::withoutGlobalScope('tenant')->orderByDesc('id')->first()?->action->value);
    }

    public function test_batch_update_is_validated_atomically(): void
    {
        $admin = User::factory()->create(['role' => UserRole::Admin]);
        $token = $admin->createToken('settings-batch-invalid')->plainTextToken;

        $invalidColumn = $this->withToken($token)->putJson('/api/settings/modules', [
            'modules' => [
                ['module_key' => 'companies', 'is_enabled' => false],
                ['module_key' => 'operational', 'hidden_columns' => ['name']],
            ],
        ]);

        $invalidColumn->assertUnprocessable()
            ->assertJsonPath('error.code', 'VALIDATION_ERROR');
        $this->assertArrayHasKey('modules.1.hidden_columns.0', $invalidColumn->json('error.details'));

        $this->withToken($token)->putJson('/api/settings/modules', [
            'modules' => [
                ['module_key' => 'companies', 'is_enabled' => false],
                ['module_key' => 'companies', 'is_enabled' => true],
            ],
        ])->assertUnprocessable()
            ->assertJsonPath('error.code', 'VALIDATION_ERROR');

        $this->withToken($token)->putJson('/api/settings/modules', [
            'modules' => [
                ['module_key' => 'companies'],
            ],
        ])->assertUnprocessable()
            ->assertJsonPath('error.code', 'VALIDATION_ERROR');

        $this->withToken($token)->putJson('/api/settings/modules', [
            'modules' => [],
        ])->assertUnprocessable()
            ->assertJsonPath('error.code', 'VALIDATION_ERROR');

        $this->assertDatabaseCount('tenant_module_settings', 0);
        $this->assertDatabaseCount('audit_log', 0);
    }

    public function test_updates_and_audits_are_isolated_between_tenants(): void
    {
        $tenantA = Tenant::factory()->create();
        $adminA = User::factory()->for($tenantA)->create(['role' => UserRole::Admin]);
        $tenantB = Tenant::factory()->create();
        $adminB = User::factory()->for($tenantB)->create(['role' => UserRole::Admin]);

        $tokenA = $adminA->createToken('tenant-a-update')->plainTextToken;
        $tokenB = $adminB->createToken('tenant-b-update')->plainTextToken;

        $this->withToken($tokenA)->putJson('/api/settings/modules/operational', [
            'is_enabled' => false,
            'hidden_columns' => ['registration_code'],
        ])->assertOk();

        Auth::forgetGuards();

        $this->withToken($tokenB)->putJson('/api/settings/modules/operational', [
            'is_enabled' => true,
            'hidden_columns' => ['notes'],
        ])->assertOk();

        $settingA = TenantModuleSetting::withoutGlobalScope('tenant')
            ->where('tenant_id', $tenantA->id)
            ->where('module_key', 'operational')
            ->sole();
        $settingB = TenantModuleSetting::withoutGlobalScope('tenant')
            ->where('tenant_id', $tenantB->id)
            ->where('module_key', 'operational')
            ->sole();

        $this->assertFalse($settingA->is_enabled);
        $this->assertSame(['registration_code'], $settingA->hidden_columns);
        $this->assertTrue($settingB->is_enabled);
        $this->assertSame(['notes'], $settingB->hidden_columns);

        $this->assertDatabaseCount('tenant_module_settings', 2);
        $this->assertSame(1, AuditLog::withoutGlobalScope('tenant')->where('tenant_id', $tenantA->id)->count());
        $this->assertSame(1, AuditLog::withoutGlobalScope('tenant')->where('tenant_id', $tenantB->id)->count());
        $this->assertDatabaseHas('audit_log', [
            'tenant_id' => $tenantA->id,
            'user_id' => $adminA->id,
            'entity_type' => 'tenant_module_settings',
        ]);

        Auth::forgetGuards();

        $this->withToken($tokenA)->getJson('/api/settings/modules')
            ->assertOk()
            ->assertJsonPath('data.2.key', 'operational')
            ->assertJsonPath('data.2.is_enabled', false)
            ->assertJsonPath('data.2.hidden_columns', ['registration_code']);

        Auth::forgetGuards();

        $this->withToken($tokenB)->getJson('/api/settings/modules')
            ->assertOk()
            ->assertJsonPath('data.2.key', 'operational')
            ->assertJsonPath('data.2.is_enabled', true)
            ->assertJsonPath('data.2.hidden_columns', ['notes']);
    }
}
