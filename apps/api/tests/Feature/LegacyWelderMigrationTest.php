<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\TestCase;

class LegacyWelderMigrationTest extends TestCase
{
    private string $databasePath;

    private string $migrationDirectory;

    private string $previousConnection;

    protected function setUp(): void
    {
        parent::setUp();

        $this->previousConnection = DB::getDefaultConnection();
        $this->databasePath = tempnam(sys_get_temp_dir(), 'werp041_').'.sqlite';
        touch($this->databasePath);
        $this->migrationDirectory = sys_get_temp_dir().'/werp041_migrations_'.Str::random(10);
        mkdir($this->migrationDirectory);

        foreach (glob(database_path('migrations/*.php')) ?: [] as $file) {
            $name = basename($file);

            if (in_array($name, [
                '2026_12_25_000029_backfill_legacy_welder_data.php',
                '2026_12_25_000030_remove_legacy_welders.php',
            ], true)) {
                continue;
            }

            copy($file, $this->migrationDirectory.'/'.$name);
        }

        config([
            'database.connections.legacy_cleanup' => array_merge(
                config('database.connections.sqlite'),
                ['database' => $this->databasePath],
            ),
        ]);
        DB::purge('legacy_cleanup');
        DB::setDefaultConnection('legacy_cleanup');

        Artisan::call('migrate', [
            '--database' => 'legacy_cleanup',
            '--path' => $this->migrationDirectory,
            '--realpath' => true,
            '--force' => true,
        ]);
    }

    protected function tearDown(): void
    {
        DB::disconnect('legacy_cleanup');
        DB::purge('legacy_cleanup');
        DB::setDefaultConnection($this->previousConnection);

        foreach (glob($this->migrationDirectory.'/*') ?: [] as $file) {
            @unlink($file);
        }
        @rmdir($this->migrationDirectory);
        @unlink($this->databasePath);

        parent::tearDown();
    }

    public function test_backfill_and_cleanup_migrations_preserve_equivalent_data_and_remove_legacy_schema(): void
    {
        $tenantA = (string) Str::uuid();
        $tenantB = (string) Str::uuid();
        $welderMulti = (string) Str::uuid();
        $welderDeletedOnly = (string) Str::uuid();
        $welderWithoutRqs = (string) Str::uuid();
        $welderB = (string) Str::uuid();

        DB::table('tenants')->insert([
            ['id' => $tenantA, 'name' => 'Tenant A'],
            ['id' => $tenantB, 'name' => 'Tenant B'],
        ]);

        DB::table('welders')->insert([
            [
                'id' => $welderMulti,
                'tenant_id' => $tenantA,
                'name' => 'Multi RQS',
                'sinete' => 'MR-01',
                'status' => 'active',
            ],
            [
                'id' => $welderDeletedOnly,
                'tenant_id' => $tenantA,
                'name' => 'Somente Deletada',
                'sinete' => 'SD-02',
                'status' => 'active',
            ],
            [
                'id' => $welderWithoutRqs,
                'tenant_id' => $tenantA,
                'name' => 'Sem RQS',
                'sinete' => 'SR-03',
                'status' => 'active',
            ],
            [
                'id' => $welderB,
                'tenant_id' => $tenantB,
                'name' => 'Soldador B',
                'sinete' => 'SB-04',
                'status' => 'active',
            ],
        ]);

        $rqsDeletedActiveHigher = $this->createRqs($tenantA, $welderMulti, 'RQS-DEL-1', [
            'status' => 'active',
            'expiration_date' => '2099-12-31',
            'deleted_at' => '2026-01-01 00:00:00',
        ]);
        $rqsExpiredHigher = $this->createRqs($tenantA, $welderMulti, 'RQS-EXP-1', [
            'status' => 'expired',
            'expiration_date' => '2035-01-01',
        ]);
        $this->createRqs($tenantA, $welderMulti, 'RQS-ISS-1', [
            'expiration_date' => '2028-01-01',
            'issue_date' => '2026-01-15',
            'created_at' => '2026-04-01 00:00:00',
        ]);
        $this->createRqs($tenantA, $welderMulti, 'RQS-NEW-1', [
            'id' => '00000000-0000-4000-8000-000000000001',
            'expiration_date' => '2028-01-01',
            'issue_date' => '2026-02-01',
            'created_at' => '2026-02-01 00:00:00',
        ]);
        $rqsWinner = $this->createRqs($tenantA, $welderMulti, 'RQS-WIN-1', [
            'id' => '00000000-0000-4000-8000-000000000002',
            'expiration_date' => '2028-01-01',
            'issue_date' => '2026-02-01',
            'created_at' => '2026-03-01 00:00:00',
        ]);
        $this->createRqs($tenantA, $welderMulti, 'RQS-TIE-1', [
            'id' => '00000000-0000-4000-8000-000000000003',
            'expiration_date' => '2028-01-01',
            'issue_date' => '2026-02-01',
            'created_at' => '2026-03-01 00:00:00',
        ]);
        $this->createRqs($tenantA, $welderMulti, 'RQS-LOW-1', [
            'expiration_date' => '2027-12-31',
            'issue_date' => '2025-01-01',
            'created_at' => '2025-01-01 00:00:00',
        ]);
        $rqsDeletedOnlyWinner = $this->createRqs($tenantA, $welderDeletedOnly, 'RQS-DEL-2', [
            'status' => 'active',
            'expiration_date' => '2031-01-01',
            'deleted_at' => '2026-04-01 00:00:00',
        ]);
        $this->createRqs($tenantA, $welderDeletedOnly, 'RQS-DEL-3', [
            'status' => 'suspended',
            'expiration_date' => '2040-01-01',
            'deleted_at' => '2026-04-01 00:00:00',
        ]);
        $rqsPartial = $this->createRqs($tenantB, $welderB, 'RQS-PARTIAL', [
            'welder_name' => 'Nome Preservado',
        ]);

        $projectId = (string) Str::uuid();
        $rqpsId = (string) Str::uuid();
        $epsId = (string) Str::uuid();
        DB::table('projects')->insert([
            'id' => $projectId,
            'tenant_id' => $tenantA,
            'code' => 'P-041',
            'name' => 'Projeto 041',
        ]);
        DB::table('rqps')->insert([
            'id' => $rqpsId,
            'tenant_id' => $tenantA,
            'code' => 'RQPS-041',
            'title' => 'RQPS 041',
            'process' => 'tig',
            'issue_date' => '2026-01-01',
        ]);
        DB::table('eps')->insert([
            'id' => $epsId,
            'tenant_id' => $tenantA,
            'rqps_id' => $rqpsId,
            'code' => 'EPS-041',
            'revision' => 'Rev. 0',
            'process' => 'tig',
        ]);

        $jointToBackfill = $this->createJoint($tenantA, $projectId, $epsId, $welderMulti, null, 'J-BF-001');
        $jointPreserved = $this->createJoint(
            $tenantA,
            $projectId,
            $epsId,
            $welderMulti,
            $rqsExpiredHigher,
            'J-BF-002',
        );
        $jointDeletedRqs = $this->createJoint(
            $tenantA,
            $projectId,
            $epsId,
            $welderDeletedOnly,
            null,
            'J-BF-003',
        );
        $jointWithoutRqs = $this->createJoint(
            $tenantA,
            $projectId,
            $epsId,
            $welderWithoutRqs,
            null,
            'J-BF-004',
        );
        $softDeletedJoint = $this->createJoint(
            $tenantA,
            $projectId,
            $epsId,
            $welderMulti,
            null,
            'J-BF-005',
            ['deleted_at' => '2026-05-01 00:00:00'],
        );

        $folderId = (string) Str::uuid();
        DB::table('folders')->insert([
            'id' => $folderId,
            'tenant_id' => $tenantA,
            'name' => 'Soldadores',
            'module_key' => 'welders',
        ]);

        $file1 = $this->createFile($tenantA, $folderId, 'legado-1.pdf');
        $file2 = $this->createFile($tenantA, $folderId, 'legado-2.pdf');
        $file3 = $this->createFile($tenantA, $folderId, 'legado-3.pdf');

        $legacyLink1 = $this->createFileLink($tenantA, $file1, 'welders', $welderMulti);
        $legacyLink2 = $this->createFileLink($tenantA, $file2, 'welders', $welderMulti);
        $existingTargetLink = $this->createFileLink($tenantA, $file2, 'rqs', $rqsWinner);
        $legacyUnmappedLink = $this->createFileLink($tenantA, $file3, 'welders', $welderWithoutRqs);

        DB::table('tenant_module_settings')->insert([
            [
                'tenant_id' => $tenantA,
                'module_key' => 'welders',
                'is_enabled' => false,
                'hidden_columns' => json_encode(['sinete', 'notes', 'status'], JSON_THROW_ON_ERROR),
            ],
            [
                'tenant_id' => $tenantB,
                'module_key' => 'welders',
                'is_enabled' => true,
                'hidden_columns' => json_encode(['registration_code', 'sinete', 'name'], JSON_THROW_ON_ERROR),
            ],
            [
                'tenant_id' => $tenantB,
                'module_key' => 'operational',
                'is_enabled' => false,
                'hidden_columns' => json_encode(['notes'], JSON_THROW_ON_ERROR),
            ],
        ]);

        Artisan::call('migrate', [
            '--database' => 'legacy_cleanup',
            '--path' => database_path('migrations/2026_12_25_000029_backfill_legacy_welder_data.php'),
            '--realpath' => true,
            '--force' => true,
        ]);

        $this->assertSame('Multi RQS', DB::table('rqs')->where('id', $rqsDeletedActiveHigher)->value('welder_name'));
        $this->assertSame('MR-01', DB::table('rqs')->where('id', $rqsDeletedActiveHigher)->value('sinete'));
        $this->assertSame('Nome Preservado', DB::table('rqs')->where('id', $rqsPartial)->value('welder_name'));
        $this->assertSame('SB-04', DB::table('rqs')->where('id', $rqsPartial)->value('sinete'));

        $this->assertSame($rqsWinner, DB::table('joints')->where('id', $jointToBackfill)->value('rqs_id'));
        $this->assertSame($rqsExpiredHigher, DB::table('joints')->where('id', $jointPreserved)->value('rqs_id'));
        $this->assertSame($rqsDeletedOnlyWinner, DB::table('joints')->where('id', $jointDeletedRqs)->value('rqs_id'));
        $this->assertNull(DB::table('joints')->where('id', $jointWithoutRqs)->value('rqs_id'));
        $this->assertSame($rqsWinner, DB::table('joints')->where('id', $softDeletedJoint)->value('rqs_id'));

        $this->assertDatabaseHas('file_links', [
            'id' => $legacyLink1,
            'tenant_id' => $tenantA,
            'file_id' => $file1,
            'entity_type' => 'rqs',
            'entity_id' => $rqsWinner,
        ]);
        $this->assertDatabaseMissing('file_links', ['id' => $legacyLink2]);
        $this->assertDatabaseHas('file_links', [
            'id' => $existingTargetLink,
            'file_id' => $file2,
            'entity_type' => 'rqs',
            'entity_id' => $rqsWinner,
        ]);
        $this->assertDatabaseHas('file_links', [
            'id' => $legacyUnmappedLink,
            'entity_type' => 'welders',
            'entity_id' => $welderWithoutRqs,
        ]);

        Artisan::call('migrate', [
            '--database' => 'legacy_cleanup',
            '--path' => database_path('migrations/2026_12_25_000030_remove_legacy_welders.php'),
            '--realpath' => true,
            '--force' => true,
        ]);

        $tenantASetting = DB::table('tenant_module_settings')
            ->where('tenant_id', $tenantA)
            ->get()
            ->keyBy('module_key');
        $this->assertSame(['operational'], $tenantASetting->keys()->all());
        $this->assertFalse((bool) $tenantASetting['operational']->is_enabled);
        $this->assertSame(['notes', 'status'], json_decode((string) $tenantASetting['operational']->hidden_columns, true, 512, JSON_THROW_ON_ERROR));

        $tenantBSettings = DB::table('tenant_module_settings')
            ->where('tenant_id', $tenantB)
            ->get()
            ->keyBy('module_key');
        $this->assertSame(['operational'], $tenantBSettings->keys()->all());
        $this->assertFalse((bool) $tenantBSettings['operational']->is_enabled);
        $this->assertSame(['notes'], json_decode((string) $tenantBSettings['operational']->hidden_columns, true, 512, JSON_THROW_ON_ERROR));

        $folder = DB::table('folders')->where('id', $folderId)->first();
        $this->assertNotNull($folder);
        $this->assertSame('Soldadores', $folder->name);
        $this->assertNull($folder->module_key);
        $this->assertSame($folderId, DB::table('files')->where('id', $file1)->value('folder_id'));
        $this->assertSame(3, DB::table('files')->where('tenant_id', $tenantA)->count());

        $this->assertSame(2, DB::table('file_links')->where('tenant_id', $tenantA)->count());
        $this->assertDatabaseHas('file_links', [
            'id' => $legacyLink1,
            'entity_type' => 'rqs',
            'entity_id' => $rqsWinner,
        ]);
        $this->assertDatabaseHas('file_links', [
            'id' => $existingTargetLink,
            'entity_type' => 'rqs',
            'entity_id' => $rqsWinner,
        ]);
        $this->assertDatabaseMissing('file_links', ['id' => $legacyUnmappedLink]);
        $this->assertSame(0, DB::table('file_links')->where('entity_type', 'welders')->count());

        $this->assertFalse(Schema::hasTable('welders'));
        $this->assertFalse(Schema::hasColumn('rqs', 'welder_id'));
        $this->assertFalse(Schema::hasColumn('joints', 'welder_id'));
        $this->assertTrue(Schema::hasColumn('rqs', 'welder_name'));
        $this->assertTrue(Schema::hasColumn('rqs', 'sinete'));
        $this->assertTrue(Schema::hasColumn('joints', 'rqs_id'));
        $this->assertSame('Multi RQS', DB::table('rqs')->where('id', $rqsWinner)->value('welder_name'));
        $this->assertSame($rqsWinner, DB::table('joints')->where('id', $jointToBackfill)->value('rqs_id'));
        $this->assertSame('2026-05-01 00:00:00', DB::table('joints')->where('id', $softDeletedJoint)->value('deleted_at'));
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function createRqs(string $tenantId, string $welderId, string $code, array $overrides = []): string
    {
        $id = (string) ($overrides['id'] ?? Str::uuid());

        DB::table('rqs')->insert(array_merge([
            'id' => $id,
            'tenant_id' => $tenantId,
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
        string $tenantId,
        string $projectId,
        string $epsId,
        string $welderId,
        ?string $rqsId,
        string $code,
        array $overrides = [],
    ): string {
        $id = (string) Str::uuid();

        DB::table('joints')->insert(array_merge([
            'id' => $id,
            'tenant_id' => $tenantId,
            'project_id' => $projectId,
            'code' => $code,
            'welder_id' => $welderId,
            'rqs_id' => $rqsId,
            'eps_id' => $epsId,
            'status' => 'pending',
        ], $overrides));

        return $id;
    }

    private function createFile(string $tenantId, string $folderId, string $name): string
    {
        $id = (string) Str::uuid();

        DB::table('files')->insert([
            'id' => $id,
            'tenant_id' => $tenantId,
            'folder_id' => $folderId,
            'name' => $name,
            'storage_key' => "tenants/{$tenantId}/{$id}.pdf",
            'mime_type' => 'application/pdf',
            'size_bytes' => 100,
        ]);

        return $id;
    }

    private function createFileLink(
        string $tenantId,
        string $fileId,
        string $entityType,
        string $entityId,
    ): string {
        $id = (string) Str::uuid();

        DB::table('file_links')->insert([
            'id' => $id,
            'tenant_id' => $tenantId,
            'file_id' => $fileId,
            'entity_type' => $entityType,
            'entity_id' => $entityId,
        ]);

        return $id;
    }
}
