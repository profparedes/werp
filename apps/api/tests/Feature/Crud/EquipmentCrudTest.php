<?php

declare(strict_types=1);

namespace Tests\Feature\Crud;

use App\Enums\EquipmentStatus;
use App\Enums\EquipmentType;
use App\Enums\UserRole;
use App\Models\AuditLog;
use App\Models\Equipment;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Tests\TestCase;

class EquipmentCrudTest extends TestCase
{
    use RefreshDatabase;

    public function test_equipments_endpoints_require_authentication(): void
    {
        $id = (string) Str::uuid();
        $payload = [
            'name' => 'Máquina de Solda',
            'type' => 'welding_machine',
            'serial_number' => 'SN-001',
        ];

        $this->getJson('/api/equipments')
            ->assertUnauthorized()
            ->assertJsonPath('error.code', 'UNAUTHENTICATED');

        $this->postJson('/api/equipments', $payload)
            ->assertUnauthorized()
            ->assertJsonPath('error.code', 'UNAUTHENTICATED');

        $this->getJson("/api/equipments/{$id}")
            ->assertUnauthorized()
            ->assertJsonPath('error.code', 'UNAUTHENTICATED');

        $this->putJson("/api/equipments/{$id}", ['name' => 'Máquina'])
            ->assertUnauthorized()
            ->assertJsonPath('error.code', 'UNAUTHENTICATED');

        $this->deleteJson("/api/equipments/{$id}")
            ->assertUnauthorized()
            ->assertJsonPath('error.code', 'UNAUTHENTICATED');
    }

    public function test_index_returns_paginated_equipments_with_search_filters_and_sorting(): void
    {
        $tenant = Tenant::factory()->create();
        $token = $this->tokenFor($tenant);

        $this->createEquipment($tenant, [
            'name' => 'Estufa de Eletrodos 01',
            'type' => EquipmentType::Oven,
            'serial_number' => 'EST-001',
            'manufacturer' => 'UES',
            'model' => 'UT-50',
            'last_calibration_date' => '2026-01-10',
            'calibration_expiration_date' => '2026-06-10',
            'status' => EquipmentStatus::Active,
        ]);
        $this->createEquipment($tenant, [
            'name' => 'Máquina de Solda MIG 02',
            'type' => EquipmentType::WeldingMachine,
            'serial_number' => 'MIG-002',
            'manufacturer' => 'Lincoln Electric',
            'model' => 'Power MIG 360',
            'last_calibration_date' => '2026-02-10',
            'calibration_expiration_date' => '2027-02-10',
            'status' => EquipmentStatus::Maintenance,
        ]);
        $this->createEquipment($tenant, [
            'name' => 'Máquina de Solda TIG 03',
            'type' => EquipmentType::WeldingMachine,
            'serial_number' => 'TIG-003',
            'manufacturer' => 'ESAB',
            'model' => 'Origo Tig 3000i',
            'last_calibration_date' => '2026-03-10',
            'calibration_expiration_date' => '2026-09-10',
            'status' => EquipmentStatus::Active,
        ]);

        $this->asToken($token)->getJson('/api/equipments?page=1&pageSize=2')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('meta.page', 1)
            ->assertJsonPath('meta.pageSize', 2)
            ->assertJsonPath('meta.total', 3)
            ->assertJsonPath('data.0.name', 'Estufa de Eletrodos 01')
            ->assertJsonPath('data.1.name', 'Máquina de Solda MIG 02')
            ->assertJsonStructure([
                'data' => [
                    '*' => [
                        'id',
                        'tenant_id',
                        'name',
                        'type',
                        'serial_number',
                        'manufacturer',
                        'model',
                        'last_calibration_date',
                        'calibration_expiration_date',
                        'status',
                        'notes',
                        'created_at',
                        'updated_at',
                    ],
                ],
                'meta' => ['page', 'pageSize', 'total'],
            ]);

        $this->asToken($token)->getJson('/api/equipments?page=2&pageSize=2')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('meta.total', 3)
            ->assertJsonPath('data.0.name', 'Máquina de Solda TIG 03');

        $this->asToken($token)->getJson('/api/equipments?search=estufa')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.serial_number', 'EST-001');

        $this->asToken($token)->getJson('/api/equipments?search=MIG-002')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.name', 'Máquina de Solda MIG 02');

        $this->asToken($token)->getJson('/api/equipments?type=welding_machine')
            ->assertOk()
            ->assertJsonPath('meta.total', 2);

        $this->asToken($token)->getJson('/api/equipments?status=active&type=welding_machine')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.serial_number', 'TIG-003');

        $this->asToken($token)->getJson('/api/equipments?calibration_expiration_from=2026-07-01')
            ->assertOk()
            ->assertJsonPath('meta.total', 2);

        $this->asToken($token)->getJson('/api/equipments?calibration_expiration_to=2026-08-01')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.serial_number', 'EST-001');

        $this->asToken($token)->getJson(
            '/api/equipments?calibration_expiration_from=2026-01-01&calibration_expiration_to=2026-12-31'
        )->assertOk()->assertJsonPath('meta.total', 2);

        $this->asToken($token)->getJson('/api/equipments?calibration_expiration_from=invalid')
            ->assertOk()
            ->assertJsonPath('meta.total', 3);

        $this->asToken($token)->getJson('/api/equipments?sort=calibration_expiration_date&direction=desc')
            ->assertOk()
            ->assertJsonPath('data.0.serial_number', 'MIG-002')
            ->assertJsonPath('data.2.serial_number', 'EST-001');

        $this->asToken($token)->getJson('/api/equipments?sort='.urlencode('name; DROP TABLE equipments'))
            ->assertOk()
            ->assertJsonPath('data.0.name', 'Estufa de Eletrodos 01');

        $this->asToken($token)->getJson('/api/equipments?unknown=anything')
            ->assertOk()
            ->assertJsonPath('meta.total', 3);
    }

    public function test_show_returns_an_item_and_404_for_unknown_other_tenant_or_deleted_records(): void
    {
        $tenantA = Tenant::factory()->create();
        $tenantB = Tenant::factory()->create();
        $tokenA = $this->tokenFor($tenantA);

        $equipmentA = $this->createEquipment($tenantA, [
            'name' => 'Equipamento A',
            'type' => EquipmentType::Instrument,
            'serial_number' => 'INS-A-001',
            'last_calibration_date' => '2026-02-01',
            'calibration_expiration_date' => '2027-02-01',
            'status' => EquipmentStatus::Active,
        ]);
        $equipmentB = $this->createEquipment($tenantB, ['name' => 'Equipamento B']);

        $this->asToken($tokenA)->getJson("/api/equipments/{$equipmentA->id}")
            ->assertOk()
            ->assertJsonPath('data.id', $equipmentA->id)
            ->assertJsonPath('data.tenant_id', $tenantA->id)
            ->assertJsonPath('data.name', 'Equipamento A')
            ->assertJsonPath('data.type', 'instrument')
            ->assertJsonPath('data.serial_number', 'INS-A-001')
            ->assertJsonPath('data.last_calibration_date', '2026-02-01')
            ->assertJsonPath('data.calibration_expiration_date', '2027-02-01')
            ->assertJsonPath('data.status', 'active');

        $this->asToken($tokenA)->getJson('/api/equipments/'.Str::uuid())
            ->assertNotFound()
            ->assertJsonPath('error.code', 'NOT_FOUND');

        $this->asToken($tokenA)->getJson("/api/equipments/{$equipmentB->id}")
            ->assertNotFound()
            ->assertJsonPath('error.code', 'NOT_FOUND');

        $equipmentA->delete();

        $this->asToken($tokenA)->getJson("/api/equipments/{$equipmentA->id}")
            ->assertNotFound()
            ->assertJsonPath('error.code', 'NOT_FOUND');
    }

    public function test_store_creates_an_equipment_in_the_current_tenant_and_audits_it(): void
    {
        $tenant = Tenant::factory()->create();
        $otherTenant = Tenant::factory()->create();
        $user = User::factory()->for($tenant)->create(['role' => UserRole::Engineer]);
        $token = $user->createToken('equipments-store')->plainTextToken;

        $payload = [
            'tenant_id' => $otherTenant->id,
            'name' => 'Máquina de Solda MIG/MAG 02',
            'type' => 'welding_machine',
            'serial_number' => 'SN-100',
            'manufacturer' => 'Lincoln Electric',
            'model' => 'Power MIG 360',
            'last_calibration_date' => '2026-01-10',
            'calibration_expiration_date' => '2027-01-10',
            'status' => 'maintenance',
            'notes' => 'Observação',
        ];

        $response = $this->asToken($token)->postJson('/api/equipments', $payload);

        $response->assertCreated()
            ->assertJsonPath('data.tenant_id', $tenant->id)
            ->assertJsonPath('data.name', 'Máquina de Solda MIG/MAG 02')
            ->assertJsonPath('data.type', 'welding_machine')
            ->assertJsonPath('data.serial_number', 'SN-100')
            ->assertJsonPath('data.manufacturer', 'Lincoln Electric')
            ->assertJsonPath('data.model', 'Power MIG 360')
            ->assertJsonPath('data.last_calibration_date', '2026-01-10')
            ->assertJsonPath('data.calibration_expiration_date', '2027-01-10')
            ->assertJsonPath('data.status', 'maintenance')
            ->assertJsonPath('data.notes', 'Observação');

        $equipmentId = $response->json('data.id');

        $this->assertDatabaseHas('equipments', [
            'id' => $equipmentId,
            'tenant_id' => $tenant->id,
            'serial_number' => 'SN-100',
            'type' => 'welding_machine',
        ]);
        $this->assertDatabaseMissing('equipments', [
            'id' => $equipmentId,
            'tenant_id' => $otherTenant->id,
        ]);

        $audit = AuditLog::withoutGlobalScope('tenant')->sole();

        $this->assertSame($tenant->id, $audit->tenant_id);
        $this->assertSame($user->id, $audit->user_id);
        $this->assertSame('equipments', $audit->entity_type);
        $this->assertSame($equipmentId, $audit->entity_id);
        $this->assertSame('create', $audit->action->value);
        $this->assertSame([
            'before' => null,
            'after' => [
                'calibration_expiration_date' => '2027-01-10',
                'last_calibration_date' => '2026-01-10',
                'manufacturer' => 'Lincoln Electric',
                'model' => 'Power MIG 360',
                'name' => 'Máquina de Solda MIG/MAG 02',
                'notes' => 'Observação',
                'serial_number' => 'SN-100',
                'status' => 'maintenance',
                'type' => 'welding_machine',
            ],
        ], $audit->diff);
    }

    public function test_store_validates_required_fields_enums_dates_and_serial_uniqueness(): void
    {
        $tenant = Tenant::factory()->create();
        $token = $this->tokenFor($tenant);

        $empty = $this->asToken($token)->postJson('/api/equipments', []);
        $empty->assertUnprocessable()->assertJsonPath('error.code', 'VALIDATION_ERROR');
        $this->assertArrayHasKey('name', $empty->json('error.details'));
        $this->assertArrayHasKey('type', $empty->json('error.details'));
        $this->assertArrayHasKey('serial_number', $empty->json('error.details'));

        $invalidType = $this->asToken($token)->postJson('/api/equipments', [
            'name' => 'Equipamento',
            'type' => 'invalid',
            'serial_number' => 'SN-1',
        ]);
        $invalidType->assertUnprocessable()->assertJsonPath('error.code', 'VALIDATION_ERROR');
        $this->assertArrayHasKey('type', $invalidType->json('error.details'));

        $invalidStatus = $this->asToken($token)->postJson('/api/equipments', [
            'name' => 'Equipamento',
            'type' => 'instrument',
            'serial_number' => 'SN-1',
            'status' => 'invalid',
        ]);
        $invalidStatus->assertUnprocessable()->assertJsonPath('error.code', 'VALIDATION_ERROR');
        $this->assertArrayHasKey('status', $invalidStatus->json('error.details'));

        $invalidDateFormat = $this->asToken($token)->postJson('/api/equipments', [
            'name' => 'Equipamento',
            'type' => 'instrument',
            'serial_number' => 'SN-1',
            'last_calibration_date' => '10/01/2026',
        ]);
        $invalidDateFormat->assertUnprocessable()->assertJsonPath('error.code', 'VALIDATION_ERROR');
        $this->assertArrayHasKey('last_calibration_date', $invalidDateFormat->json('error.details'));

        $invalidCalendarDate = $this->asToken($token)->postJson('/api/equipments', [
            'name' => 'Equipamento',
            'type' => 'instrument',
            'serial_number' => 'SN-1',
            'calibration_expiration_date' => '2026-02-30',
        ]);
        $invalidCalendarDate->assertUnprocessable()->assertJsonPath('error.code', 'VALIDATION_ERROR');
        $this->assertArrayHasKey('calibration_expiration_date', $invalidCalendarDate->json('error.details'));

        $invalidDates = $this->asToken($token)->postJson('/api/equipments', [
            'name' => 'Equipamento',
            'type' => 'instrument',
            'serial_number' => 'SN-1',
            'last_calibration_date' => '2026-03-01',
            'calibration_expiration_date' => '2026-02-01',
        ]);
        $invalidDates->assertUnprocessable()->assertJsonPath('error.code', 'VALIDATION_ERROR');
        $this->assertArrayHasKey('calibration_expiration_date', $invalidDates->json('error.details'));

        // Número de série é o identificador único por tenant (inclui soft-deleted).
        $this->createEquipment($tenant, ['serial_number' => 'SN-DUP']);

        $duplicate = $this->asToken($token)->postJson('/api/equipments', [
            'name' => 'Outro equipamento',
            'type' => 'oven',
            'serial_number' => 'SN-DUP',
        ]);
        $duplicate->assertUnprocessable()->assertJsonPath('error.code', 'VALIDATION_ERROR');
        $this->assertArrayHasKey('serial_number', $duplicate->json('error.details'));

        $softDeleted = $this->createEquipment($tenant, ['serial_number' => 'SN-SOFT']);
        $softDeleted->delete();

        $reuseDeleted = $this->asToken($token)->postJson('/api/equipments', [
            'name' => 'Reutilizando série',
            'type' => 'oven',
            'serial_number' => 'SN-SOFT',
        ]);
        $reuseDeleted->assertUnprocessable()->assertJsonPath('error.code', 'VALIDATION_ERROR');
        $this->assertArrayHasKey('serial_number', $reuseDeleted->json('error.details'));

        $this->assertDatabaseCount('equipments', 2);
        $this->assertDatabaseCount('audit_log', 0);

        $minimal = $this->asToken($token)->postJson('/api/equipments', [
            'name' => 'Equipamento Mínimo',
            'type' => 'other',
            'serial_number' => 'SN-MIN',
        ]);
        $minimal->assertCreated()
            ->assertJsonPath('data.last_calibration_date', null)
            ->assertJsonPath('data.calibration_expiration_date', null)
            ->assertJsonPath('data.status', 'active');
    }

    public function test_update_changes_fields_audits_the_diff_and_rejects_duplicate_serial(): void
    {
        $tenant = Tenant::factory()->create();
        $user = User::factory()->for($tenant)->create(['role' => UserRole::Inspector]);
        $token = $user->createToken('equipments-update')->plainTextToken;

        $equipment = $this->createEquipment($tenant, [
            'name' => 'Nome Antigo',
            'type' => EquipmentType::Oven,
            'serial_number' => 'SN-OWN',
            'manufacturer' => null,
            'model' => null,
            'last_calibration_date' => '2026-01-01',
            'calibration_expiration_date' => '2027-01-01',
            'status' => EquipmentStatus::Active,
            'notes' => null,
        ]);

        $response = $this->asToken($token)->putJson("/api/equipments/{$equipment->id}", [
            'name' => 'Nome Novo',
            'type' => 'instrument',
            'serial_number' => 'SN-OWN',
            'manufacturer' => 'Fluke',
            'status' => 'inactive',
        ]);

        $response->assertOk()
            ->assertJsonPath('data.id', $equipment->id)
            ->assertJsonPath('data.name', 'Nome Novo')
            ->assertJsonPath('data.type', 'instrument')
            ->assertJsonPath('data.serial_number', 'SN-OWN')
            ->assertJsonPath('data.manufacturer', 'Fluke')
            ->assertJsonPath('data.status', 'inactive');

        $audit = AuditLog::withoutGlobalScope('tenant')->sole();
        $this->assertSame('update', $audit->action->value);
        $this->assertSame('equipments', $audit->entity_type);
        $this->assertSame($equipment->id, $audit->entity_id);
        $this->assertSame($user->id, $audit->user_id);
        $this->assertSame([
            'before' => [
                'manufacturer' => null,
                'name' => 'Nome Antigo',
                'status' => 'active',
                'type' => 'oven',
            ],
            'after' => [
                'manufacturer' => 'Fluke',
                'name' => 'Nome Novo',
                'status' => 'inactive',
                'type' => 'instrument',
            ],
        ], $audit->diff);

        $this->createEquipment($tenant, ['serial_number' => 'SN-DUP']);

        $duplicate = $this->asToken($token)->putJson("/api/equipments/{$equipment->id}", [
            'serial_number' => 'SN-DUP',
        ]);
        $duplicate->assertUnprocessable()->assertJsonPath('error.code', 'VALIDATION_ERROR');
        $this->assertArrayHasKey('serial_number', $duplicate->json('error.details'));

        $invalid = $this->asToken($token)->putJson("/api/equipments/{$equipment->id}", [
            'type' => 'invalid',
            'status' => 'invalid',
            'last_calibration_date' => '2026-02-30',
        ]);
        $invalid->assertUnprocessable()->assertJsonPath('error.code', 'VALIDATION_ERROR');
        foreach (['type', 'status', 'last_calibration_date'] as $field) {
            $this->assertArrayHasKey($field, $invalid->json('error.details'));
        }

        $viewer = User::factory()->for($tenant)->create(['role' => UserRole::Viewer]);
        $viewerToken = $viewer->createToken('equipments-update-forbidden')->plainTextToken;
        $this->asToken($viewerToken)->putJson("/api/equipments/{$equipment->id}", [
            'name' => 'Sem permissão',
        ])->assertForbidden()->assertJsonPath('error.code', 'FORBIDDEN');

        $this->assertDatabaseHas('equipments', [
            'id' => $equipment->id,
            'name' => 'Nome Novo',
            'type' => 'instrument',
            'serial_number' => 'SN-OWN',
            'status' => 'inactive',
        ]);
        $this->assertDatabaseCount('audit_log', 1);
    }

    public function test_update_keeps_calibration_dates_coherent_with_the_stored_record(): void
    {
        $tenant = Tenant::factory()->create();
        $token = $this->tokenFor($tenant);

        $equipment = $this->createEquipment($tenant, [
            'serial_number' => 'SN-DATES',
            'last_calibration_date' => '2026-03-01',
            'calibration_expiration_date' => '2026-04-01',
        ]);

        // Apenas validade, anterior à última calibração atual.
        $invalidExpiration = $this->asToken($token)->putJson("/api/equipments/{$equipment->id}", [
            'calibration_expiration_date' => '2026-02-01',
        ]);
        $invalidExpiration->assertUnprocessable()->assertJsonPath('error.code', 'VALIDATION_ERROR');
        $this->assertArrayHasKey('calibration_expiration_date', $invalidExpiration->json('error.details'));

        // Apenas última calibração, posterior à validade atual.
        $invalidLast = $this->asToken($token)->putJson("/api/equipments/{$equipment->id}", [
            'last_calibration_date' => '2026-05-01',
        ]);
        $invalidLast->assertUnprocessable()->assertJsonPath('error.code', 'VALIDATION_ERROR');
        $this->assertArrayHasKey('calibration_expiration_date', $invalidLast->json('error.details'));

        // Datas coerentes são aceitas.
        $this->asToken($token)->putJson("/api/equipments/{$equipment->id}", [
            'last_calibration_date' => '2026-03-15',
            'calibration_expiration_date' => '2026-04-15',
        ])->assertOk()
            ->assertJsonPath('data.last_calibration_date', '2026-03-15')
            ->assertJsonPath('data.calibration_expiration_date', '2026-04-15');

        // Limpar a última calibração remove a comparação.
        $this->asToken($token)->putJson("/api/equipments/{$equipment->id}", [
            'last_calibration_date' => null,
        ])->assertOk()
            ->assertJsonPath('data.last_calibration_date', null)
            ->assertJsonPath('data.calibration_expiration_date', '2026-04-15');

        $this->assertDatabaseHas('equipments', [
            'id' => $equipment->id,
            'last_calibration_date' => null,
            'calibration_expiration_date' => '2026-04-15',
        ]);
        $this->assertSame(2, AuditLog::withoutGlobalScope('tenant')->where('action', 'update')->count());
    }

    public function test_destroy_soft_deletes_and_audits_without_hard_deleting(): void
    {
        $tenant = Tenant::factory()->create();
        $user = User::factory()->for($tenant)->create(['role' => UserRole::Admin]);
        $token = $user->createToken('equipments-delete')->plainTextToken;

        $equipment = $this->createEquipment($tenant, [
            'name' => 'Equipamento a excluir',
            'type' => EquipmentType::WeldingMachine,
            'serial_number' => 'SN-DEL',
            'manufacturer' => 'Fabricante X',
            'model' => 'Modelo Y',
            'last_calibration_date' => '2026-02-01',
            'calibration_expiration_date' => '2027-02-01',
            'status' => EquipmentStatus::Inactive,
            'notes' => 'Observação',
        ]);

        $this->asToken($token)->deleteJson("/api/equipments/{$equipment->id}")
            ->assertOk()
            ->assertJsonPath('data', null);

        $this->assertSoftDeleted('equipments', ['id' => $equipment->id]);
        $this->assertDatabaseHas('equipments', ['id' => $equipment->id]);

        $audit = AuditLog::withoutGlobalScope('tenant')->sole();
        $this->assertSame('delete', $audit->action->value);
        $this->assertSame('equipments', $audit->entity_type);
        $this->assertSame($equipment->id, $audit->entity_id);
        $this->assertSame($user->id, $audit->user_id);
        $this->assertSame([
            'before' => [
                'calibration_expiration_date' => '2027-02-01',
                'last_calibration_date' => '2026-02-01',
                'manufacturer' => 'Fabricante X',
                'model' => 'Modelo Y',
                'name' => 'Equipamento a excluir',
                'notes' => 'Observação',
                'serial_number' => 'SN-DEL',
                'status' => 'inactive',
                'type' => 'welding_machine',
            ],
            'after' => null,
        ], $audit->diff);

        $this->asToken($token)->getJson("/api/equipments/{$equipment->id}")
            ->assertNotFound();
        $this->asToken($token)->deleteJson("/api/equipments/{$equipment->id}")
            ->assertNotFound();
        $this->asToken($token)->getJson('/api/equipments')
            ->assertOk()
            ->assertJsonPath('meta.total', 0)
            ->assertJsonPath('data', []);
    }

    public function test_viewer_is_read_only_and_write_roles_follow_the_default_policy(): void
    {
        $tenant = Tenant::factory()->create();
        $equipment = $this->createEquipment($tenant, ['serial_number' => 'SN-BASE']);

        $viewer = User::factory()->for($tenant)->create(['role' => UserRole::Viewer]);
        $viewerToken = $viewer->createToken('equipments-viewer')->plainTextToken;

        $this->asToken($viewerToken)->getJson('/api/equipments')
            ->assertOk()
            ->assertJsonPath('meta.total', 1);
        $this->asToken($viewerToken)->getJson("/api/equipments/{$equipment->id}")
            ->assertOk()
            ->assertJsonPath('data.id', $equipment->id);

        $this->asToken($viewerToken)->postJson('/api/equipments', [
            'name' => 'Sem permissão',
            'type' => 'oven',
            'serial_number' => 'SN-VIEWER',
        ])->assertForbidden()->assertJsonPath('error.code', 'FORBIDDEN');

        $this->asToken($viewerToken)->putJson("/api/equipments/{$equipment->id}", [
            'name' => 'Sem permissão',
        ])->assertForbidden()->assertJsonPath('error.code', 'FORBIDDEN');

        $this->asToken($viewerToken)->deleteJson("/api/equipments/{$equipment->id}")
            ->assertForbidden()
            ->assertJsonPath('error.code', 'FORBIDDEN');

        foreach ([UserRole::Admin, UserRole::Engineer, UserRole::Inspector] as $role) {
            $user = User::factory()->for($tenant)->create(['role' => $role]);
            $token = $user->createToken('equipments-write-'.$role->value)->plainTextToken;

            $this->asToken($token)->postJson('/api/equipments', [
                'name' => 'Equipamento '.$role->value,
                'type' => 'oven',
                'serial_number' => 'SN-'.$role->value,
            ])->assertCreated()
                ->assertJsonPath('data.tenant_id', $tenant->id);
        }

        $this->assertDatabaseCount('equipments', 4);
        $this->assertDatabaseCount('audit_log', 3);
    }

    public function test_tenants_are_isolated_in_lists_writes_and_serial_uniqueness(): void
    {
        $tenantA = Tenant::factory()->create();
        $tenantB = Tenant::factory()->create();
        $tokenA = $this->tokenFor($tenantA);
        $tokenB = $this->tokenFor($tenantB);

        $equipmentA = $this->createEquipment($tenantA, ['serial_number' => 'SN-SAME']);
        $equipmentB = $this->createEquipment($tenantB, ['serial_number' => 'SN-OTHER']);

        $this->asToken($tokenA)->getJson('/api/equipments')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.id', $equipmentA->id);

        $this->asToken($tokenA)->getJson("/api/equipments/{$equipmentB->id}")
            ->assertNotFound();
        $this->asToken($tokenA)->putJson("/api/equipments/{$equipmentB->id}", ['name' => 'Invasão'])
            ->assertNotFound();
        $this->asToken($tokenA)->deleteJson("/api/equipments/{$equipmentB->id}")
            ->assertNotFound();

        // O mesmo número de série é permitido em outro tenant (unicidade por tenant).
        $this->asToken($tokenB)->postJson('/api/equipments', [
            'name' => 'Mesma série em outro tenant',
            'type' => 'instrument',
            'serial_number' => 'SN-SAME',
        ])->assertCreated();

        $this->asToken($tokenA)->postJson('/api/equipments', [
            'name' => 'Mesma série em outro tenant',
            'type' => 'instrument',
            'serial_number' => 'SN-OTHER',
        ])->assertCreated();

        $this->assertDatabaseHas('equipments', ['id' => $equipmentA->id, 'tenant_id' => $tenantA->id]);
        $this->assertDatabaseHas('equipments', ['id' => $equipmentB->id, 'tenant_id' => $tenantB->id]);
        $this->assertDatabaseCount('equipments', 4);
        $this->assertSame(1, AuditLog::withoutGlobalScope('tenant')->where('tenant_id', $tenantA->id)->count());
        $this->assertSame(1, AuditLog::withoutGlobalScope('tenant')->where('tenant_id', $tenantB->id)->count());
    }

    private function tokenFor(Tenant $tenant, UserRole $role = UserRole::Admin): string
    {
        $user = User::factory()->for($tenant)->create(['role' => $role]);

        return $user->createToken('equipments-test')->plainTextToken;
    }

    private function asToken(string $token): static
    {
        Auth::forgetGuards();

        return $this->withToken($token);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function createEquipment(Tenant $tenant, array $attributes = []): Equipment
    {
        return Equipment::factory()->create([
            'tenant_id' => $tenant->id,
            ...$attributes,
        ]);
    }
}
