<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\DocumentStatus;
use App\Enums\RqsStatus;
use App\Enums\WeldingPosition;
use App\Enums\WeldingProcess;
use App\Enums\WeldingStandard;
use App\Models\Eps;
use App\Models\Ieis;
use App\Models\Project;
use App\Models\Rqps;
use App\Models\Rqs;
use App\Models\Tenant;
use App\Models\Welder;
use App\Services\TenantContext;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class TechnicalDocumentsSchemaTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        app(TenantContext::class)->clear();

        parent::tearDown();
    }

    public function test_documents_use_uuid_tenant_context_casts_dates_and_relationships(): void
    {
        $tenant = Tenant::factory()->create();
        $context = app(TenantContext::class);
        $context->set($tenant->id);

        $welder = Welder::create([
            'name' => 'João Soldador',
            'sinete' => 'JS01',
        ]);

        $project = Project::create([
            'code' => 'OS-100/2026',
            'name' => 'Montagem da linha 2',
        ]);

        $rqs = Rqs::create([
            'welder_id' => $welder->id,
            'code' => 'RQS-001/2026',
            'process' => WeldingProcess::Tig,
            'standard' => WeldingStandard::AsmeIx,
            'position' => WeldingPosition::G6,
            'thickness_range' => '3,0–12,7 mm',
            'diameter_range' => '≥ 60,3 mm',
            'issue_date' => '2026-01-10',
            'expiration_date' => '2028-01-10',
            'status' => RqsStatus::Active,
            'notes' => 'Qualificação inicial',
        ]);

        $rqps = Rqps::create([
            'code' => 'RQPS-001/2026',
            'title' => 'Qualificação TIG em aço carbono',
            'process' => WeldingProcess::Tig,
            'standard' => WeldingStandard::AwsD11,
            'thickness_range' => '3,0–12,7 mm',
            'revision' => 'Rev. 1',
            'issue_date' => '2026-02-01',
            'expiration_date' => '2028-02-01',
            'status' => DocumentStatus::Active,
            'notes' => 'Aprovada pelo cliente',
        ]);

        $eps = Eps::create([
            'rqps_id' => $rqps->id,
            'code' => 'EPS-001/2026',
            'revision' => 'Rev. 2',
            'process' => WeldingProcess::MigMag,
            'description' => 'Especificação de soldagem MIG/MAG',
            'essential_parameters' => 'Corrente 180–220 A; tensão 22–26 V',
            'status' => DocumentStatus::Active,
            'notes' => 'Parâmetros validados',
        ]);

        $ieis = Ieis::create([
            'eps_id' => $eps->id,
            'project_id' => $project->id,
            'code' => 'IEIS-001/2026',
            'revision' => 'Rev. 0',
            'description' => 'Instrução de execução da junta',
            'status' => DocumentStatus::Active,
            'notes' => 'Emitida para a OS-100',
        ]);

        foreach ([$rqs, $rqps, $eps, $ieis] as $model) {
            $this->assertTrue(Str::isUuid($model->id));
            $this->assertFalse($model->incrementing);
            $this->assertSame($tenant->id, $model->tenant_id);
            $this->assertTrue($model->tenant->is($tenant));
        }

        $rqs->refresh();
        $rqps->refresh();
        $eps->refresh();
        $ieis->refresh();

        $this->assertSame(WeldingProcess::Tig, $rqs->process);
        $this->assertSame(WeldingStandard::AsmeIx, $rqs->standard);
        $this->assertSame(WeldingPosition::G6, $rqs->position);
        $this->assertSame(RqsStatus::Active, $rqs->status);
        $this->assertInstanceOf(Carbon::class, $rqs->issue_date);
        $this->assertSame('2026-01-10', $rqs->issue_date->toDateString());
        $this->assertSame('2028-01-10', $rqs->expiration_date->toDateString());

        $this->assertSame(WeldingProcess::Tig, $rqps->process);
        $this->assertSame(WeldingStandard::AwsD11, $rqps->standard);
        $this->assertSame(DocumentStatus::Active, $rqps->status);
        $this->assertSame('2026-02-01', $rqps->issue_date->toDateString());
        $this->assertSame('2028-02-01', $rqps->expiration_date->toDateString());

        $this->assertSame(WeldingProcess::MigMag, $eps->process);
        $this->assertSame(DocumentStatus::Active, $eps->status);

        $this->assertSame(DocumentStatus::Active, $ieis->status);

        $this->assertTrue($rqs->welder->is($welder));
        $this->assertCount(1, $welder->rqs()->get());
        $this->assertTrue($welder->rqs()->first()?->is($rqs));

        $this->assertTrue($eps->rqps->is($rqps));
        $this->assertCount(1, $rqps->eps()->get());
        $this->assertTrue($rqps->eps()->first()?->is($eps));

        $this->assertTrue($ieis->eps->is($eps));
        $this->assertTrue($ieis->project->is($project));
        $this->assertCount(1, $eps->ieis()->get());
        $this->assertCount(1, $project->ieis()->get());

        $this->assertCount(1, $tenant->rqs()->get());
        $this->assertCount(1, $tenant->rqps()->get());
        $this->assertCount(1, $tenant->eps()->get());
        $this->assertCount(1, $tenant->ieis()->get());

        $this->assertDatabaseHas('rqs', ['id' => $rqs->id, 'tenant_id' => $tenant->id, 'welder_id' => $welder->id]);
        $this->assertDatabaseHas('rqps', ['id' => $rqps->id, 'tenant_id' => $tenant->id]);
        $this->assertDatabaseHas('eps', ['id' => $eps->id, 'tenant_id' => $tenant->id, 'rqps_id' => $rqps->id]);
        $this->assertDatabaseHas('ieis', [
            'id' => $ieis->id,
            'tenant_id' => $tenant->id,
            'eps_id' => $eps->id,
            'project_id' => $project->id,
        ]);
    }

    public function test_documents_apply_expected_defaults_and_optional_fields(): void
    {
        $tenant = Tenant::factory()->create();
        $context = app(TenantContext::class);
        $context->set($tenant->id);

        $chain = $this->createDocumentChain($tenant, 'DEF');

        $rqs = Rqs::create([
            'welder_id' => $chain['welder']->id,
            'code' => 'RQS-MIN',
            'process' => WeldingProcess::Er,
            'issue_date' => '2026-03-01',
            'expiration_date' => '2027-03-01',
        ])->refresh();

        $rqps = Rqps::create([
            'code' => 'RQPS-MIN',
            'title' => 'RQPS mínima',
            'process' => WeldingProcess::Fcaw,
            'issue_date' => '2026-03-01',
        ])->refresh();

        $eps = Eps::create([
            'rqps_id' => $rqps->id,
            'code' => 'EPS-MIN',
            'revision' => 'Rev. 0',
            'process' => WeldingProcess::Saw,
        ])->refresh();

        $ieis = Ieis::create([
            'eps_id' => $eps->id,
            'project_id' => $chain['project']->id,
            'code' => 'IEIS-MIN',
            'revision' => 'Rev. 0',
        ])->refresh();

        $this->assertSame(RqsStatus::Active, $rqs->status);
        $this->assertNull($rqs->standard);
        $this->assertNull($rqs->position);
        $this->assertNull($rqs->thickness_range);
        $this->assertNull($rqs->diameter_range);
        $this->assertNull($rqs->notes);

        $this->assertSame(DocumentStatus::Active, $rqps->status);
        $this->assertNull($rqps->standard);
        $this->assertNull($rqps->thickness_range);
        $this->assertNull($rqps->revision);
        $this->assertNull($rqps->expiration_date);
        $this->assertNull($rqps->notes);

        $this->assertSame(DocumentStatus::Active, $eps->status);
        $this->assertNull($eps->description);
        $this->assertNull($eps->essential_parameters);
        $this->assertNull($eps->notes);

        $this->assertSame(DocumentStatus::Active, $ieis->status);
        $this->assertNull($ieis->description);
        $this->assertNull($ieis->notes);
    }

    public function test_global_scope_and_soft_delete_isolate_documents_by_tenant(): void
    {
        $tenantA = Tenant::factory()->create();
        $tenantB = Tenant::factory()->create();

        $chainA = $this->createDocumentChain($tenantA, 'A');
        $chainB = $this->createDocumentChain($tenantB, 'B');

        $context = app(TenantContext::class);
        $context->set($tenantA->id);

        $models = [
            Rqs::class => [$chainA['rqs'], $chainB['rqs']],
            Rqps::class => [$chainA['rqps'], $chainB['rqps']],
            Eps::class => [$chainA['eps'], $chainB['eps']],
            Ieis::class => [$chainA['ieis'], $chainB['ieis']],
        ];

        foreach ($models as $class => [$own, $other]) {
            $this->assertSame(1, $class::query()->count());
            $this->assertTrue($class::query()->firstOrFail()->is($own));
            $this->assertFalse($class::query()->whereKey($other->id)->exists());

            $own->delete();

            $this->assertSoftDeleted($own->getTable(), ['id' => $own->id]);
            $this->assertSame(0, $class::query()->count());
            $this->assertSame(1, $class::withTrashed()->count());
        }

        $context->clear();

        foreach ($models as $class => [$own, $other]) {
            $this->assertSame(1, $class::query()->count());
            $this->assertSame(2, $class::withTrashed()->count());
        }
    }

    public function test_unique_constraints_are_scoped_by_tenant(): void
    {
        $tenantA = Tenant::factory()->create();
        $tenantB = Tenant::factory()->create();

        $chainA = $this->createDocumentChain($tenantA, 'A');
        $this->createDocumentChain($tenantB, 'A');

        $duplicates = [
            fn () => Rqs::create([
                'tenant_id' => $tenantA->id,
                'welder_id' => $chainA['welder']->id,
                'code' => 'RQS-A',
                'process' => WeldingProcess::Tig,
                'issue_date' => '2026-01-01',
                'expiration_date' => '2027-01-01',
            ]),
            fn () => Rqps::create([
                'tenant_id' => $tenantA->id,
                'code' => 'RQPS-A',
                'title' => 'Duplicada',
                'process' => WeldingProcess::Tig,
                'issue_date' => '2026-01-01',
            ]),
            fn () => Eps::create([
                'tenant_id' => $tenantA->id,
                'rqps_id' => $chainA['rqps']->id,
                'code' => 'EPS-A',
                'revision' => 'Rev. 1',
                'process' => WeldingProcess::Tig,
            ]),
            fn () => Ieis::create([
                'tenant_id' => $tenantA->id,
                'eps_id' => $chainA['eps']->id,
                'project_id' => $chainA['project']->id,
                'code' => 'IEIS-A',
                'revision' => 'Rev. 1',
            ]),
        ];

        foreach ($duplicates as $createDuplicate) {
            try {
                $createDuplicate();
                $this->fail('Era esperada uma violação de unicidade por tenant.');
            } catch (QueryException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_check_constraints_reject_invalid_document_values(): void
    {
        $tenant = Tenant::factory()->create();
        $chain = $this->createDocumentChain($tenant, 'CHK');

        $cases = [
            'rqs' => [
                'id' => (string) Str::uuid(),
                'tenant_id' => $tenant->id,
                'welder_id' => $chain['welder']->id,
                'code' => 'RQS-INV-1',
                'process' => 'laser',
                'issue_date' => '2026-01-01',
                'expiration_date' => '2027-01-01',
            ],
            'rqs_position' => [
                'id' => (string) Str::uuid(),
                'tenant_id' => $tenant->id,
                'welder_id' => $chain['welder']->id,
                'code' => 'RQS-INV-2',
                'process' => 'tig',
                'position' => '7g',
                'issue_date' => '2026-01-01',
                'expiration_date' => '2027-01-01',
            ],
            'rqps' => [
                'id' => (string) Str::uuid(),
                'tenant_id' => $tenant->id,
                'code' => 'RQPS-INV',
                'title' => 'Inválida',
                'process' => 'tig',
                'status' => 'expired',
                'issue_date' => '2026-01-01',
            ],
            'eps' => [
                'id' => (string) Str::uuid(),
                'tenant_id' => $tenant->id,
                'rqps_id' => $chain['rqps']->id,
                'code' => 'EPS-INV',
                'revision' => 'Rev. 0',
                'process' => 'laser',
            ],
            'ieis' => [
                'id' => (string) Str::uuid(),
                'tenant_id' => $tenant->id,
                'eps_id' => $chain['eps']->id,
                'project_id' => $chain['project']->id,
                'code' => 'IEIS-INV',
                'revision' => 'Rev. 0',
                'status' => 'expired',
            ],
        ];

        foreach ($cases as $case => $row) {
            $table = str_contains($case, '_') ? explode('_', $case)[0] : $case;

            try {
                DB::table($table)->insert($row);
                $this->fail("Era esperado que a constraint de {$table} rejeitasse o valor inválido.");
            } catch (QueryException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_foreign_keys_restrict_parent_deletion_and_tenant_cascade_removes_documents(): void
    {
        $tenant = Tenant::factory()->create();
        $chain = $this->createDocumentChain($tenant, 'FK');

        $this->assertDeletionBlocked(fn () => $chain['welder']->forceDelete());
        $this->assertDeletionBlocked(fn () => $chain['rqps']->forceDelete());
        $this->assertDeletionBlocked(fn () => $chain['eps']->forceDelete());
        $this->assertDeletionBlocked(fn () => $chain['project']->forceDelete());

        $chain['rqs']->forceDelete();
        $chain['ieis']->forceDelete();
        $chain['eps']->forceDelete();
        $chain['rqps']->forceDelete();

        $this->assertSame(0, Rqs::withTrashed()->count());
        $this->assertSame(0, Eps::withTrashed()->count());
        $this->assertSame(0, Ieis::withTrashed()->count());

        $cascadeTenant = Tenant::factory()->create();
        $this->createDocumentChain($cascadeTenant, 'CASCADE');

        $cascadeTenant->delete();

        foreach (['rqs', 'rqps', 'eps', 'ieis'] as $table) {
            $this->assertDatabaseCount($table, 0);
        }
    }

    /**
     * @return array{welder: Welder, project: Project, rqs: Rqs, rqps: Rqps, eps: Eps, ieis: Ieis}
     */
    private function createDocumentChain(Tenant $tenant, string $suffix): array
    {
        $welder = Welder::create([
            'tenant_id' => $tenant->id,
            'name' => "Soldador {$suffix}",
            'sinete' => "SIN-{$suffix}",
        ]);

        $project = Project::create([
            'tenant_id' => $tenant->id,
            'code' => "OS-{$suffix}",
            'name' => "Projeto {$suffix}",
        ]);

        $rqs = Rqs::create([
            'tenant_id' => $tenant->id,
            'welder_id' => $welder->id,
            'code' => "RQS-{$suffix}",
            'process' => WeldingProcess::Tig,
            'issue_date' => '2026-01-01',
            'expiration_date' => '2027-01-01',
        ]);

        $rqps = Rqps::create([
            'tenant_id' => $tenant->id,
            'code' => "RQPS-{$suffix}",
            'title' => "RQPS {$suffix}",
            'process' => WeldingProcess::Tig,
            'issue_date' => '2026-01-01',
        ]);

        $eps = Eps::create([
            'tenant_id' => $tenant->id,
            'rqps_id' => $rqps->id,
            'code' => "EPS-{$suffix}",
            'revision' => 'Rev. 0',
            'process' => WeldingProcess::Tig,
        ]);

        $ieis = Ieis::create([
            'tenant_id' => $tenant->id,
            'eps_id' => $eps->id,
            'project_id' => $project->id,
            'code' => "IEIS-{$suffix}",
            'revision' => 'Rev. 0',
        ]);

        return compact('welder', 'project', 'rqs', 'rqps', 'eps', 'ieis');
    }

    private function assertDeletionBlocked(callable $delete): void
    {
        try {
            $delete();
            $this->fail('Era esperado que a FK RESTRICT bloqueasse a exclusão do registro pai.');
        } catch (QueryException) {
            $this->addToAssertionCount(1);
        }
    }
}
