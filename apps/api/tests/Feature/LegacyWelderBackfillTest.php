<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Eps;
use App\Models\Project;
use App\Models\Tenant;
use App\Services\TenantContext;
use App\Support\Database\LegacyWelderBackfill;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class LegacyWelderBackfillTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        app(TenantContext::class)->clear();

        parent::tearDown();
    }

    public function test_backfill_fills_rqs_identity_including_soft_deleted_and_preserves_existing_values(): void
    {
        $tenant = Tenant::factory()->create();
        $welderA = $this->createWelder($tenant, 'Carlos Silva', 'CS-01');
        $welderB = $this->createWelder($tenant, 'Ana Souza', 'AS-02');

        $deletedRqsId = $this->createRqs($tenant, $welderA, 'RQS-BF-001', [
            'deleted_at' => '2026-02-01 00:00:00',
        ]);
        $partialRqsId = $this->createRqs($tenant, $welderB, 'RQS-BF-002', [
            'welder_name' => 'Nome Preservado',
        ]);
        $blankRqsId = $this->createRqs($tenant, $welderA, 'RQS-BF-003', [
            'welder_name' => '   ',
            'sinete' => '',
        ]);

        $result = (new LegacyWelderBackfill)->run();

        $this->assertSame(3, $result['rqs_identity_updated']);

        $this->assertDatabaseHas('rqs', [
            'id' => $deletedRqsId,
            'welder_name' => 'Carlos Silva',
            'sinete' => 'CS-01',
        ]);
        $this->assertDatabaseHas('rqs', [
            'id' => $partialRqsId,
            'welder_name' => 'Nome Preservado',
            'sinete' => 'AS-02',
        ]);
        $this->assertDatabaseHas('rqs', [
            'id' => $blankRqsId,
            'welder_name' => 'Carlos Silva',
            'sinete' => 'CS-01',
        ]);

        $secondRun = (new LegacyWelderBackfill)->run();

        $this->assertSame([
            'rqs_identity_updated' => 0,
            'joints_linked' => 0,
            'file_links_remapped' => 0,
            'file_links_deduplicated' => 0,
        ], $secondRun);
    }

    public function test_backfill_links_joints_using_deterministic_rqs_priority_and_preserves_existing_links(): void
    {
        $tenant = Tenant::factory()->create();
        $project = Project::factory()->create(['tenant_id' => $tenant->id]);
        $eps = Eps::factory()->create(['tenant_id' => $tenant->id]);

        $welderMulti = $this->createWelder($tenant, 'Multi RQS', 'MR-01');
        $welderDeletedOnly = $this->createWelder($tenant, 'Somente Deletada', 'SD-02');
        $welderWithoutRqs = $this->createWelder($tenant, 'Sem RQS', 'SR-03');

        $deletedActiveHigher = '00000000-0000-4000-8000-000000000010';
        $this->createRqs($tenant, $welderMulti, 'RQS-DEL-1', [
            'id' => $deletedActiveHigher,
            'status' => 'active',
            'expiration_date' => '2099-12-31',
            'deleted_at' => '2026-01-01 00:00:00',
        ]);

        $expiredHigher = $this->createRqs($tenant, $welderMulti, 'RQS-EXP-1', [
            'status' => 'expired',
            'expiration_date' => '2035-01-01',
        ]);

        $sameExpEarlierIssue = $this->createRqs($tenant, $welderMulti, 'RQS-ISS-1', [
            'expiration_date' => '2028-01-01',
            'issue_date' => '2026-01-15',
            'created_at' => '2026-04-01 00:00:00',
        ]);

        $newerCreated = $this->createRqs($tenant, $welderMulti, 'RQS-NEW-1', [
            'id' => '00000000-0000-4000-8000-000000000001',
            'expiration_date' => '2028-01-01',
            'issue_date' => '2026-02-01',
            'created_at' => '2026-02-01 00:00:00',
        ]);

        $winner = $this->createRqs($tenant, $welderMulti, 'RQS-WIN-1', [
            'id' => '00000000-0000-4000-8000-000000000002',
            'expiration_date' => '2028-01-01',
            'issue_date' => '2026-02-01',
            'created_at' => '2026-03-01 00:00:00',
        ]);

        $higherIdTie = $this->createRqs($tenant, $welderMulti, 'RQS-TIE-1', [
            'id' => '00000000-0000-4000-8000-000000000003',
            'expiration_date' => '2028-01-01',
            'issue_date' => '2026-02-01',
            'created_at' => '2026-03-01 00:00:00',
        ]);

        $lowerExpiration = $this->createRqs($tenant, $welderMulti, 'RQS-LOW-1', [
            'expiration_date' => '2027-12-31',
            'issue_date' => '2025-01-01',
            'created_at' => '2025-01-01 00:00:00',
        ]);

        $deletedOnlyWinner = $this->createRqs($tenant, $welderDeletedOnly, 'RQS-DEL-2', [
            'status' => 'active',
            'expiration_date' => '2031-01-01',
            'deleted_at' => '2026-04-01 00:00:00',
        ]);
        $this->createRqs($tenant, $welderDeletedOnly, 'RQS-DEL-3', [
            'status' => 'suspended',
            'expiration_date' => '2040-01-01',
            'deleted_at' => '2026-04-01 00:00:00',
        ]);

        $jointToBackfill = $this->createJoint($tenant, $project, $eps, $welderMulti, null, 'J-BF-001');
        $jointPreserved = $this->createJoint(
            $tenant,
            $project,
            $eps,
            $welderMulti,
            $expiredHigher,
            'J-BF-002'
        );
        $jointDeletedRqs = $this->createJoint(
            $tenant,
            $project,
            $eps,
            $welderDeletedOnly,
            null,
            'J-BF-003'
        );
        $jointWithoutRqs = $this->createJoint(
            $tenant,
            $project,
            $eps,
            $welderWithoutRqs,
            null,
            'J-BF-004'
        );
        $softDeletedJoint = $this->createJoint(
            $tenant,
            $project,
            $eps,
            $welderMulti,
            null,
            'J-BF-005',
            ['deleted_at' => '2026-05-01 00:00:00']
        );

        $result = (new LegacyWelderBackfill)->run();

        $this->assertSame(3, $result['joints_linked']);
        $this->assertSame($winner, DB::table('joints')->where('id', $jointToBackfill)->value('rqs_id'));
        $this->assertSame($expiredHigher, DB::table('joints')->where('id', $jointPreserved)->value('rqs_id'));
        $this->assertSame(
            $deletedOnlyWinner,
            DB::table('joints')->where('id', $jointDeletedRqs)->value('rqs_id')
        );
        $this->assertNull(DB::table('joints')->where('id', $jointWithoutRqs)->value('rqs_id'));
        $this->assertSame($winner, DB::table('joints')->where('id', $softDeletedJoint)->value('rqs_id'));

        $this->assertNotSame($winner, $higherIdTie);
        $this->assertNotSame($winner, $sameExpEarlierIssue);
        $this->assertNotSame($winner, $newerCreated);
        $this->assertNotSame($winner, $lowerExpiration);
        $this->assertNotSame($winner, $deletedActiveHigher);

        $secondRun = (new LegacyWelderBackfill)->run();

        $this->assertSame(0, $secondRun['joints_linked']);
        $this->assertSame($winner, DB::table('joints')->where('id', $jointToBackfill)->value('rqs_id'));
    }

    public function test_backfill_remaps_legacy_file_links_deduplicates_target_and_preserves_unmapped_welders(): void
    {
        $tenant = Tenant::factory()->create();
        $mappedWelder = $this->createWelder($tenant, 'Soldador Mapeado', 'SM-01');
        $unmappedWelder = $this->createWelder($tenant, 'Soldador Pendente', 'SP-02');
        $mappedRqs = $this->createRqs($tenant, $mappedWelder, 'RQS-FL-001');

        $file1 = $this->createFile($tenant, 'legado-1.pdf');
        $file2 = $this->createFile($tenant, 'legado-2.pdf');
        $file3 = $this->createFile($tenant, 'legado-3.pdf');

        $legacyLink1 = $this->createFileLink($tenant, $file1, 'welders', $mappedWelder);
        $legacyLink2 = $this->createFileLink($tenant, $file2, 'welders', $mappedWelder);
        $existingTargetLink = $this->createFileLink($tenant, $file2, 'rqs', $mappedRqs);
        $legacyUnmappedLink = $this->createFileLink($tenant, $file3, 'welders', $unmappedWelder);

        $result = (new LegacyWelderBackfill)->run();

        $this->assertSame(1, $result['file_links_remapped']);
        $this->assertSame(1, $result['file_links_deduplicated']);

        $this->assertDatabaseHas('file_links', [
            'id' => $legacyLink1,
            'tenant_id' => $tenant->id,
            'file_id' => $file1,
            'entity_type' => 'rqs',
            'entity_id' => $mappedRqs,
        ]);
        $this->assertDatabaseMissing('file_links', ['id' => $legacyLink2]);
        $this->assertDatabaseHas('file_links', [
            'id' => $existingTargetLink,
            'file_id' => $file2,
            'entity_type' => 'rqs',
            'entity_id' => $mappedRqs,
        ]);
        $this->assertDatabaseHas('file_links', [
            'id' => $legacyUnmappedLink,
            'tenant_id' => $tenant->id,
            'file_id' => $file3,
            'entity_type' => 'welders',
            'entity_id' => $unmappedWelder,
        ]);
        $this->assertSame(1, DB::table('file_links')->where('file_id', $file2)->count());

        $secondRun = (new LegacyWelderBackfill)->run();

        $this->assertSame(0, $secondRun['file_links_remapped']);
        $this->assertSame(0, $secondRun['file_links_deduplicated']);
        $this->assertSame(3, DB::table('file_links')->where('tenant_id', $tenant->id)->count());
    }

    private function createWelder(Tenant $tenant, string $name, string $sinete): string
    {
        $id = (string) Str::uuid();

        DB::table('welders')->insert([
            'id' => $id,
            'tenant_id' => $tenant->id,
            'name' => $name,
            'sinete' => $sinete,
            'status' => 'active',
        ]);

        return $id;
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function createRqs(Tenant $tenant, string $welderId, string $code, array $overrides = []): string
    {
        $id = (string) ($overrides['id'] ?? Str::uuid());

        DB::table('rqs')->insert(array_merge([
            'id' => $id,
            'tenant_id' => $tenant->id,
            'welder_id' => $welderId,
            'welder_name' => null,
            'sinete' => null,
            'code' => $code,
            'process' => 'tig',
            'issue_date' => '2026-01-01',
            'expiration_date' => '2027-01-01',
            'status' => 'active',
            'created_at' => '2026-01-01 00:00:00',
            'updated_at' => '2026-01-01 00:00:00',
        ], $overrides));

        return $id;
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function createJoint(
        Tenant $tenant,
        Project $project,
        Eps $eps,
        string $welderId,
        ?string $rqsId,
        string $code,
        array $overrides = [],
    ): string {
        $id = (string) Str::uuid();

        DB::table('joints')->insert(array_merge([
            'id' => $id,
            'tenant_id' => $tenant->id,
            'project_id' => $project->id,
            'code' => $code,
            'welder_id' => $welderId,
            'rqs_id' => $rqsId,
            'eps_id' => $eps->id,
            'status' => 'pending',
        ], $overrides));

        return $id;
    }

    private function createFile(Tenant $tenant, string $name): string
    {
        $id = (string) Str::uuid();

        DB::table('files')->insert([
            'id' => $id,
            'tenant_id' => $tenant->id,
            'name' => $name,
            'storage_key' => "tenants/{$tenant->id}/{$id}.pdf",
            'mime_type' => 'application/pdf',
            'size_bytes' => 100,
        ]);

        return $id;
    }

    private function createFileLink(
        Tenant $tenant,
        string $fileId,
        string $entityType,
        string $entityId,
    ): string {
        $id = (string) Str::uuid();

        DB::table('file_links')->insert([
            'id' => $id,
            'tenant_id' => $tenant->id,
            'file_id' => $fileId,
            'entity_type' => $entityType,
            'entity_id' => $entityId,
        ]);

        return $id;
    }
}
