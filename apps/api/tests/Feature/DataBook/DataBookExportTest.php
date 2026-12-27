<?php

declare(strict_types=1);

namespace Tests\Feature\DataBook;

use App\Enums\InspectionResult;
use App\Enums\JointStatus;
use App\Enums\RqsStatus;
use App\Enums\UserRole;
use App\Models\AuditLog;
use App\Models\Company;
use App\Models\Eps;
use App\Models\FileLink;
use App\Models\Ieis;
use App\Models\Inspection;
use App\Models\Inspector;
use App\Models\Joint;
use App\Models\Project;
use App\Models\Rqps;
use App\Models\Rqs;
use App\Models\Tenant;
use App\Models\User;
use App\Services\TenantContext;
use App\Support\Files\StorageKey;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\DemoTenantSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\Support\Files\FileCenterTestHelpers;
use Tests\TestCase;
use ZipArchive;

class DataBookExportTest extends TestCase
{
    use FileCenterTestHelpers;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config()->set('storage.disk', 'supabase');
        config()->set('storage.url_ttl_seconds', 900);
        config()->set('storage.max_upload_bytes', 20971520);

        Storage::fake('supabase');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        app(TenantContext::class)->clear();

        parent::tearDown();
    }

    public function test_data_book_endpoint_requires_authentication(): void
    {
        $projectId = (string) Str::uuid();

        $this->getJson("/api/projects/{$projectId}/data-book")
            ->assertUnauthorized()
            ->assertJsonPath('error.code', 'UNAUTHENTICATED');
    }

    public function test_export_builds_zip_with_pdf_summary_manifest_checklist_and_linked_pdfs(): void
    {
        $tenant = Tenant::factory()->create();
        $user = User::factory()->for($tenant)->create(['role' => UserRole::Admin]);
        $token = $user->createToken('data-book-main')->plainTextToken;

        $company = Company::factory()->create([
            'tenant_id' => $tenant->id,
            'name' => 'Empresa Cliente Data Book',
        ]);
        $project = Project::factory()->create([
            'tenant_id' => $tenant->id,
            'company_id' => $company->id,
            'code' => 'OS-2026-100',
            'name' => 'Projeto Data Book Principal',
        ]);
        $rqps = Rqps::factory()->create(['tenant_id' => $tenant->id, 'code' => 'RQPS-DB-001']);
        $eps = Eps::factory()->create([
            'tenant_id' => $tenant->id,
            'rqps_id' => $rqps->id,
            'code' => 'EPS-DB-001',
        ]);
        $ieis = Ieis::factory()->create([
            'tenant_id' => $tenant->id,
            'eps_id' => $eps->id,
            'project_id' => $project->id,
            'code' => 'IEIS-DB-001',
        ]);
        $rqs = Rqs::factory()->create([
            'tenant_id' => $tenant->id,
            'welder_name' => 'Soldador Data Book',
            'sinete' => 'SD-01',
            'code' => 'RQS-DB-001',
            'status' => RqsStatus::Expired,
            'expiration_date' => now()->subDay()->toDateString(),
        ]);
        $joint = Joint::factory()->create([
            'tenant_id' => $tenant->id,
            'project_id' => $project->id,
            'rqs_id' => $rqs->id,
            'eps_id' => $eps->id,
            'code' => 'J-DB-100',
            'status' => JointStatus::Rejected,
        ]);
        $jointWithoutInspection = Joint::factory()->create([
            'tenant_id' => $tenant->id,
            'project_id' => $project->id,
            'rqs_id' => $rqs->id,
            'eps_id' => $eps->id,
            'code' => 'J-DB-101',
            'status' => JointStatus::Welded,
        ]);
        $inspector = Inspector::factory()->create([
            'tenant_id' => $tenant->id,
            'name' => 'Inspetor Data Book',
        ]);
        $rejectedInspection = Inspection::factory()->create([
            'tenant_id' => $tenant->id,
            'joint_id' => $joint->id,
            'inspector_id' => $inspector->id,
            'code' => 'LAU-DB-100',
            'result' => InspectionResult::Rejected,
        ]);
        $pendingInspection = Inspection::factory()->create([
            'tenant_id' => $tenant->id,
            'joint_id' => $joint->id,
            'inspector_id' => $inspector->id,
            'code' => 'LAU-DB-101',
            'result' => InspectionResult::Pending,
        ]);

        $pdfBytes = "%PDF-1.4\nconteudo do laudo data book\n%%EOF\n";
        $pdfFile = $this->createStoredFile($tenant, [
            'name' => 'Laudo Final.pdf',
            'mime_type' => StorageKey::MIME_PDF,
            'size_bytes' => strlen($pdfBytes),
        ]);
        Storage::disk('supabase')->put($pdfFile->storage_key, $pdfBytes);

        $imageBytes = 'conteudo de imagem da junta';
        $imageFile = $this->createStoredFile($tenant, [
            'name' => 'Foto da junta.png',
            'mime_type' => 'image/png',
            'size_bytes' => strlen($imageBytes),
        ]);
        Storage::disk('supabase')->put($imageFile->storage_key, $imageBytes);

        foreach ([$pdfFile, $imageFile] as $file) {
            FileLink::query()->create([
                'tenant_id' => $tenant->id,
                'file_id' => $file->id,
                'entity_type' => 'projects',
                'entity_id' => $project->id,
            ]);
        }

        $response = $this->asToken($token)->get("/api/projects/{$project->id}/data-book");

        $response->assertOk();
        $this->assertStringStartsWith('application/zip', (string) $response->headers->get('Content-Type'));
        $this->assertStringContainsString(
            'attachment; filename="data-book-os-2026-100.zip"',
            (string) $response->headers->get('Content-Disposition'),
        );
        $this->assertSame('1', $response->headers->get('X-WERP-DataBook-Files-Included'));
        $this->assertSame('0', $response->headers->get('X-WERP-DataBook-Files-Omitted'));
        $this->assertSame([], $this->decodeWarningsHeader($response));

        $entries = $this->zipEntries((string) $response->getContent());
        $this->assertArrayHasKey('data-book.pdf', $entries);
        $this->assertArrayHasKey('resumo.json', $entries);
        $this->assertArrayHasKey('links-assinados.json', $entries);
        $this->assertArrayHasKey('LEIA-ME.txt', $entries);
        $this->assertStringStartsWith('%PDF-1.4', $entries['data-book.pdf']);
        $this->assertStringContainsString('OS-2026-100', $entries['data-book.pdf']);
        $this->assertStringContainsString('RQS-DB-001', $entries['data-book.pdf']);
        $this->assertStringContainsString('J-DB-100', $entries['data-book.pdf']);
        $this->assertStringContainsString('LAU-DB-100', $entries['data-book.pdf']);
        $this->assertStringContainsString('Laudo Final.pdf', $entries['data-book.pdf']);

        $pdfZipPath = sprintf('pdfs/%s-%s', $pdfFile->id, 'Laudo-Final.pdf');
        $this->assertArrayHasKey($pdfZipPath, $entries);
        $this->assertSame($pdfBytes, $entries[$pdfZipPath]);
        $this->assertCount(5, $entries);

        $summary = json_decode($entries['resumo.json'], true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame('OS-2026-100', $summary['project']['code']);
        $this->assertSame($company->name, $summary['company']['name']);
        $this->assertSame(
            [
                'ieis' => 1,
                'eps' => 1,
                'rqps' => 1,
                'rqs' => 1,
                'joints' => 2,
                'inspections' => 2,
                'files' => 2,
                'pdfs_total' => 1,
                'pdfs_included' => 1,
                'pdfs_omitted' => 0,
            ],
            $summary['counts'],
        );
        $this->assertSame('IEIS-DB-001', $summary['ieis'][0]['code']);
        $this->assertSame('EPS-DB-001', $summary['eps'][0]['code']);
        $this->assertSame('RQPS-DB-001', $summary['rqps'][0]['code']);
        $this->assertSame('RQS-DB-001', $summary['rqs'][0]['code']);
        $this->assertSame('Soldador Data Book', $summary['rqs'][0]['welder_name']);
        $this->assertSame('SD-01', $summary['rqs'][0]['welder_sinete']);
        $this->assertArrayNotHasKey('welder_id', $summary['rqs'][0]);
        $this->assertSame('J-DB-100', $summary['joints'][0]['code']);
        $this->assertSame($rqs->id, $summary['joints'][0]['rqs_id']);
        $this->assertSame('Soldador Data Book', $summary['joints'][0]['welder_name']);
        $this->assertSame('LAU-DB-100', $summary['inspections'][0]['code']);
        $this->assertSame('J-DB-100', $summary['inspections'][0]['joint_code']);
        $this->assertSame(
            [
                'total' => 10,
                'errors' => 3,
                'warnings' => 7,
                'infos' => 0,
            ],
            $summary['checklist']['summary'],
        );

        $checklistItems = $summary['checklist']['items'];
        $checklistCodes = array_count_values(array_column($checklistItems, 'code'));
        $this->assertSame(1, $checklistCodes['rqs_expired']);
        $this->assertSame(1, $checklistCodes['joint_rejected']);
        $this->assertSame(1, $checklistCodes['inspection_rejected']);
        $this->assertSame(1, $checklistCodes['inspection_pending']);
        $this->assertSame(1, $checklistCodes['joint_without_inspection']);
        $this->assertSame(5, $checklistCodes['missing_attachment']);

        $checklistLabels = array_column($checklistItems, 'entity_label', 'code');
        $this->assertSame('RQS-DB-001', $checklistLabels['rqs_expired']);
        $this->assertSame('J-DB-100', $checklistLabels['joint_rejected']);
        $this->assertSame('LAU-DB-100', $checklistLabels['inspection_rejected']);
        $this->assertSame('LAU-DB-101', $checklistLabels['inspection_pending']);
        $this->assertSame('J-DB-101', $checklistLabels['joint_without_inspection']);

        $missingAttachmentLabels = array_values(array_map(
            static fn (array $item): string => (string) $item['entity_label'],
            array_filter(
                $checklistItems,
                static fn (array $item): bool => $item['code'] === 'missing_attachment',
            ),
        ));
        sort($missingAttachmentLabels);
        $this->assertSame(
            ['EPS-DB-001', 'IEIS-DB-001', 'LAU-DB-100', 'LAU-DB-101', 'RQPS-DB-001'],
            $missingAttachmentLabels,
        );

        $filesByName = [];
        foreach ($summary['files'] as $file) {
            $filesByName[$file['name']] = $file;
            $this->assertNotEmpty($file['signed_url']);
            $this->assertNotEmpty($file['url_expires_at']);
            $this->assertSame($project->id, $file['linked_to'][0]['entity_id']);
        }
        $this->assertTrue($filesByName['Laudo Final.pdf']['included_in_zip']);
        $this->assertSame($pdfZipPath, $filesByName['Laudo Final.pdf']['zip_path']);
        $this->assertFalse($filesByName['Foto da junta.png']['included_in_zip']);
        $this->assertSame('not_pdf', $filesByName['Foto da junta.png']['reason']);

        $manifest = json_decode($entries['links-assinados.json'], true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame('OS-2026-100', $manifest['project_code']);
        $this->assertCount(2, $manifest['files']);
        $this->assertSame($summary['files'], $manifest['files']);
        $this->assertStringContainsString('OS-2026-100', $entries['LEIA-ME.txt']);
        $this->assertStringContainsString('Nenhum aviso de geração do pacote', $entries['LEIA-ME.txt']);
        $this->assertStringContainsString('pdfs/', $entries['LEIA-ME.txt']);

        $audit = AuditLog::withoutGlobalScope('tenant')
            ->where('entity_type', 'data_books')
            ->where('entity_id', $project->id)
            ->sole();
        $this->assertSame($tenant->id, $audit->tenant_id);
        $this->assertSame($user->id, $audit->user_id);
        $this->assertSame('create', $audit->action->value);
        $this->assertSame('export', $audit->diff['event']);
        $this->assertSame('OS-2026-100', $audit->diff['project_code']);
        $this->assertSame('data-book-os-2026-100.zip', $audit->diff['filename']);
        $this->assertSame(2, $audit->diff['files_total']);
        $this->assertSame(1, $audit->diff['pdfs_included']);
        $this->assertSame(0, $audit->diff['pdfs_omitted']);
        $this->assertSame($summary['checklist']['summary'], $audit->diff['checklist']);
        $this->assertSame([], $audit->diff['warnings']);

        $this->assertSame(
            $rqs->id,
            $summary['rqs'][0]['id'],
        );
        $this->assertSame('LAU-DB-100', $rejectedInspection->code);
        $this->assertSame('LAU-DB-101', $pendingInspection->code);
        $this->assertTrue($jointWithoutInspection->inspections()->doesntExist());
    }

    public function test_export_denies_foreign_tenant_deleted_and_missing_projects(): void
    {
        $tenantA = Tenant::factory()->create();
        $tenantB = Tenant::factory()->create();
        $tokenA = $this->tokenFor($tenantA);

        $projectB = Project::factory()->create(['tenant_id' => $tenantB->id]);
        $this->asToken($tokenA)
            ->get("/api/projects/{$projectB->id}/data-book")
            ->assertNotFound()
            ->assertJsonPath('error.code', 'NOT_FOUND');

        $deletedProject = Project::factory()->create(['tenant_id' => $tenantA->id]);
        $deletedProject->delete();
        $this->asToken($tokenA)
            ->get("/api/projects/{$deletedProject->id}/data-book")
            ->assertNotFound();

        $this->asToken($tokenA)
            ->get('/api/projects/'.Str::uuid().'/data-book')
            ->assertNotFound();

        $this->assertDatabaseCount('audit_log', 0);

        $viewerToken = $this->tokenFor($tenantA, UserRole::Viewer);
        $ownProject = Project::factory()->create(['tenant_id' => $tenantA->id]);
        $this->asToken($viewerToken)
            ->get("/api/projects/{$ownProject->id}/data-book")
            ->assertOk();
    }

    public function test_export_for_project_without_links_returns_valid_package_and_checklist_info(): void
    {
        $tenant = Tenant::factory()->create();
        $user = User::factory()->for($tenant)->create(['role' => UserRole::Viewer]);
        $token = $user->createToken('data-book-empty')->plainTextToken;
        $project = Project::factory()->create([
            'tenant_id' => $tenant->id,
            'company_id' => null,
            'code' => 'OS-EMPTY-001',
            'name' => 'Projeto Sem Vínculos',
        ]);

        $response = $this->asToken($token)->get("/api/projects/{$project->id}/data-book");

        $response->assertOk();
        $this->assertSame('0', $response->headers->get('X-WERP-DataBook-Files-Included'));
        $this->assertSame('0', $response->headers->get('X-WERP-DataBook-Files-Omitted'));
        $this->assertSame([], $this->decodeWarningsHeader($response));

        $entries = $this->zipEntries((string) $response->getContent());
        $this->assertCount(4, $entries);
        $this->assertArrayHasKey('data-book.pdf', $entries);
        $this->assertArrayHasKey('resumo.json', $entries);
        $this->assertArrayHasKey('links-assinados.json', $entries);
        $this->assertArrayHasKey('LEIA-ME.txt', $entries);
        $this->assertStringStartsWith('%PDF-1.4', $entries['data-book.pdf']);

        $summary = json_decode($entries['resumo.json'], true, 512, JSON_THROW_ON_ERROR);
        $this->assertNull($summary['company']);
        $this->assertSame(0, $summary['counts']['files']);
        $this->assertSame([], $summary['files']);
        $this->assertSame(
            [
                'total' => 1,
                'errors' => 0,
                'warnings' => 0,
                'infos' => 1,
            ],
            $summary['checklist']['summary'],
        );
        $this->assertSame('no_linked_files', $summary['checklist']['items'][0]['code']);
        $this->assertSame('projects', $summary['checklist']['items'][0]['entity_type']);

        $manifest = json_decode($entries['links-assinados.json'], true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame([], $manifest['files']);
    }

    public function test_export_checklist_uses_rqs_identity_and_flags_joint_without_rqs(): void
    {
        $tenant = Tenant::factory()->create();
        $user = User::factory()->for($tenant)->create(['role' => UserRole::Viewer]);
        $token = $user->createToken('data-book-rqs-identity')->plainTextToken;
        $project = Project::factory()->create(['tenant_id' => $tenant->id]);
        $rqs = Rqs::factory()->create([
            'tenant_id' => $tenant->id,
            'welder_name' => 'Soldador Suspenso',
            'sinete' => 'SS-01',
            'code' => 'RQS-SUSPENDED',
            'status' => RqsStatus::Suspended,
            'issue_date' => now()->subMonth()->toDateString(),
            'expiration_date' => now()->addYear()->toDateString(),
        ]);
        $junction = Joint::factory()->create([
            'tenant_id' => $tenant->id,
            'project_id' => $project->id,
            'rqs_id' => $rqs->id,
            'code' => 'J-RQS-1',
        ]);
        $jointWithoutRqs = Joint::factory()->create([
            'tenant_id' => $tenant->id,
            'project_id' => $project->id,
            'rqs_id' => $rqs->id,
            'code' => 'J-ORPHAN',
        ]);
        $jointWithoutRqs->update(['rqs_id' => null]);
        $this->assertNotNull($junction->rqs_id);
        $this->assertNull($jointWithoutRqs->fresh()->rqs_id);

        $response = $this->asToken($token)->get("/api/projects/{$project->id}/data-book");
        $response->assertOk();

        $entries = $this->zipEntries((string) $response->getContent());
        $summary = json_decode($entries['resumo.json'], true, 512, JSON_THROW_ON_ERROR);

        $this->assertSame('Soldador Suspenso', $summary['rqs'][0]['welder_name']);
        $this->assertSame('SS-01', $summary['rqs'][0]['welder_sinete']);
        $this->assertArrayNotHasKey('welder_id', $summary['rqs'][0]);
        $jointsByCode = array_column($summary['joints'], null, 'code');
        $this->assertSame($rqs->id, $jointsByCode['J-RQS-1']['rqs_id']);
        $this->assertSame('RQS-SUSPENDED', $jointsByCode['J-RQS-1']['rqs_code']);
        $this->assertSame('Soldador Suspenso', $jointsByCode['J-RQS-1']['welder_name']);
        $this->assertNull($jointsByCode['J-ORPHAN']['rqs_id']);
        $this->assertNull($jointsByCode['J-ORPHAN']['rqs_code']);

        $codes = array_count_values(array_column($summary['checklist']['items'], 'code'));
        $this->assertSame(1, $codes['rqs_suspended']);
        $this->assertSame(1, $codes['joint_without_rqs']);
        $this->assertArrayNotHasKey('welder_without_rqs', $codes);

        $itemsByCode = array_column($summary['checklist']['items'], null, 'code');
        $this->assertSame('RQS-SUSPENDED', $itemsByCode['rqs_suspended']['entity_label']);
        $this->assertStringContainsString('Soldador Suspenso', $itemsByCode['rqs_suspended']['message']);
        $this->assertSame('J-ORPHAN', $itemsByCode['joint_without_rqs']['entity_label']);
        $this->assertSame('Junta J-ORPHAN não possui RQS vinculada.', $itemsByCode['joint_without_rqs']['message']);
    }

    public function test_export_respects_limits_and_reports_missing_or_omitted_pdfs(): void
    {
        config()->set('data_book.max_pdf_files', 2);
        config()->set('data_book.max_single_pdf_bytes', 100);
        config()->set('data_book.max_total_pdf_bytes', 150);

        $tenant = Tenant::factory()->create();
        $user = User::factory()->for($tenant)->create(['role' => UserRole::Admin]);
        $token = $user->createToken('data-book-limits')->plainTextToken;
        $project = Project::factory()->create([
            'tenant_id' => $tenant->id,
            'code' => 'OS-LIMITS-001',
        ]);

        $definitions = [
            ['name' => 'a-included.pdf', 'bytes' => 70, 'store' => true],
            ['name' => 'b-missing.pdf', 'bytes' => 10, 'store' => false],
            ['name' => 'c-total.pdf', 'bytes' => 80, 'store' => true],
            ['name' => 'd-count.pdf', 'bytes' => 10, 'store' => true],
            ['name' => 'e-big.pdf', 'bytes' => 150, 'store' => true],
        ];
        $files = [];

        foreach ($definitions as $definition) {
            $content = str_repeat('x', $definition['bytes']);
            $file = $this->createStoredFile($tenant, [
                'name' => $definition['name'],
                'mime_type' => StorageKey::MIME_PDF,
                'size_bytes' => $definition['bytes'],
            ]);

            if ($definition['store']) {
                Storage::disk('supabase')->put($file->storage_key, $content);
            }

            FileLink::query()->create([
                'tenant_id' => $tenant->id,
                'file_id' => $file->id,
                'entity_type' => 'projects',
                'entity_id' => $project->id,
            ]);

            $files[$definition['name']] = $file;
        }

        $response = $this->asToken($token)->get("/api/projects/{$project->id}/data-book");

        $response->assertOk();
        $this->assertSame('2', $response->headers->get('X-WERP-DataBook-Files-Included'));
        $this->assertSame('3', $response->headers->get('X-WERP-DataBook-Files-Omitted'));

        $warnings = $this->decodeWarningsHeader($response);
        $this->assertCount(3, $warnings);
        $joinedWarnings = implode(' ', $warnings);
        $this->assertStringContainsString('b-missing.pdf', $joinedWarnings);
        $this->assertStringContainsString('e-big.pdf', $joinedWarnings);
        $this->assertStringContainsString('Limite de 2 PDF(s)', $joinedWarnings);

        $entries = $this->zipEntries((string) $response->getContent());
        $this->assertArrayHasKey(
            sprintf('pdfs/%s-a-included.pdf', $files['a-included.pdf']->id),
            $entries,
        );
        $this->assertArrayHasKey(
            sprintf('pdfs/%s-c-total.pdf', $files['c-total.pdf']->id),
            $entries,
        );
        $this->assertArrayNotHasKey(
            sprintf('pdfs/%s-b-missing.pdf', $files['b-missing.pdf']->id),
            $entries,
        );
        $this->assertArrayNotHasKey(
            sprintf('pdfs/%s-d-count.pdf', $files['d-count.pdf']->id),
            $entries,
        );
        $this->assertArrayNotHasKey(
            sprintf('pdfs/%s-e-big.pdf', $files['e-big.pdf']->id),
            $entries,
        );

        $summary = json_decode($entries['resumo.json'], true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame(5, $summary['counts']['pdfs_total']);
        $this->assertSame(2, $summary['counts']['pdfs_included']);
        $this->assertSame(3, $summary['counts']['pdfs_omitted']);
        $this->assertCount(5, $summary['files']);

        $reasons = [];
        foreach ($summary['files'] as $file) {
            $reasons[$file['name']] = $file['reason'];
            $this->assertNotEmpty($file['signed_url']);
        }
        $this->assertNull($reasons['a-included.pdf']);
        $this->assertSame('missing_object', $reasons['b-missing.pdf']);
        $this->assertNull($reasons['c-total.pdf']);
        $this->assertSame('max_files', $reasons['d-count.pdf']);
        $this->assertSame('file_too_large', $reasons['e-big.pdf']);
        $this->assertSame($warnings, $summary['warnings']);

        $manifest = json_decode($entries['links-assinados.json'], true, 512, JSON_THROW_ON_ERROR);
        $this->assertCount(5, $manifest['files']);
    }

    public function test_seeded_demo_project_export_is_coherent_with_its_links_and_checklist(): void
    {
        $this->seed(DatabaseSeeder::class);

        $project = null;
        $token = null;
        $pdfBytes = "%PDF-1.4\nlaudo seed demo\n%%EOF\n";

        app(TenantContext::class)->run(DemoTenantSeeder::TENANT_ID, function () use (&$project, &$token, $pdfBytes): void {
            $project = Project::query()->where('code', 'OS-2026-001')->firstOrFail();
            $tenant = Tenant::query()->findOrFail(DemoTenantSeeder::TENANT_ID);
            $user = User::query()->where('email', 'admin@soldaforte.example')->firstOrFail();
            $token = $user->createToken('data-book-seed')->plainTextToken;
            $ieis = Ieis::query()->where('code', 'IEIS-2026-001')->firstOrFail();

            $file = $this->createStoredFile($tenant, [
                'name' => 'Laudo Seed.pdf',
                'mime_type' => StorageKey::MIME_PDF,
                'size_bytes' => strlen($pdfBytes),
            ]);
            Storage::disk('supabase')->put($file->storage_key, $pdfBytes);

            foreach ([
                ['entity_type' => 'projects', 'entity_id' => $project->id],
                ['entity_type' => 'ieis', 'entity_id' => $ieis->id],
            ] as $link) {
                FileLink::query()->create([
                    'tenant_id' => $tenant->id,
                    'file_id' => $file->id,
                    'entity_type' => $link['entity_type'],
                    'entity_id' => $link['entity_id'],
                ]);
            }
        });

        $this->assertNotNull($project);
        $this->assertNotNull($token);

        $response = $this->asToken($token)->get("/api/projects/{$project->id}/data-book");
        $response->assertOk();
        $this->assertSame('1', $response->headers->get('X-WERP-DataBook-Files-Included'));
        $this->assertSame('0', $response->headers->get('X-WERP-DataBook-Files-Omitted'));

        $entries = $this->zipEntries((string) $response->getContent());
        $summary = json_decode($entries['resumo.json'], true, 512, JSON_THROW_ON_ERROR);

        $this->assertSame('OS-2026-001', $summary['project']['code']);
        $this->assertSame('Petroquímica Atlântico S.A.', $summary['company']['name']);
        $this->assertSame(
            [
                'ieis' => 3,
                'eps' => 3,
                'rqps' => 3,
                'rqs' => 3,
                'joints' => 4,
                'inspections' => 5,
                'files' => 1,
                'pdfs_total' => 1,
                'pdfs_included' => 1,
                'pdfs_omitted' => 0,
            ],
            $summary['counts'],
        );
        $this->assertSame('J-003', $summary['joints'][2]['code']);
        $this->assertSame('rejected', $summary['joints'][2]['status']);
        $this->assertSame(
            [
                'total' => 17,
                'errors' => 2,
                'warnings' => 15,
                'infos' => 0,
            ],
            $summary['checklist']['summary'],
        );

        $checklistCodes = array_count_values(array_column($summary['checklist']['items'], 'code'));
        $this->assertSame(1, $checklistCodes['rqs_expiring_soon']);
        $this->assertSame(1, $checklistCodes['joint_rejected']);
        $this->assertSame(1, $checklistCodes['joint_without_inspection']);
        $this->assertSame(1, $checklistCodes['inspection_rejected']);
        $this->assertSame(13, $checklistCodes['missing_attachment']);

        $labels = array_column($summary['checklist']['items'], 'entity_label', 'code');
        $this->assertSame('RQS-2026-002', $labels['rqs_expiring_soon']);
        $this->assertSame('J-003', $labels['joint_rejected']);
        $this->assertSame('J-004', $labels['joint_without_inspection']);
        $this->assertSame('LAU-2026-005', $labels['inspection_rejected']);

        $this->assertSame('Laudo Seed.pdf', $summary['files'][0]['name']);
        $this->assertTrue($summary['files'][0]['included_in_zip']);
        $this->assertCount(2, $summary['files'][0]['linked_to']);

        $this->assertStringContainsString('OS-2026-001', $entries['data-book.pdf']);
        $this->assertStringContainsString('LAU-2026-005', $entries['data-book.pdf']);
    }

    /**
     * @return list<string>
     */
    private function decodeWarningsHeader(TestResponse $response): array
    {
        $encoded = (string) $response->headers->get('X-WERP-DataBook-Warnings');
        $decoded = base64_decode($encoded, true);

        $this->assertIsString($decoded);

        $warnings = json_decode($decoded, true, 512, JSON_THROW_ON_ERROR);
        $this->assertIsArray($warnings);

        return array_values(array_map(static fn (mixed $item): string => (string) $item, $warnings));
    }

    /**
     * @return array<string, string>
     */
    private function zipEntries(string $binary): array
    {
        $path = tempnam(sys_get_temp_dir(), 'werp-databook-test-');
        $this->assertIsString($path);
        file_put_contents($path, $binary);

        $zip = new ZipArchive;
        $opened = $zip->open($path);

        if ($opened !== true) {
            @unlink($path);
            $this->fail('ZIP inválido retornado pelo endpoint de Data Book.');
        }

        $entries = [];

        try {
            for ($index = 0; $index < $zip->numFiles; $index++) {
                $name = $zip->getNameIndex($index);
                $contents = $zip->getFromIndex($index);
                $this->assertIsString($name);
                $this->assertIsString($contents);
                $entries[$name] = $contents;
            }
        } finally {
            $zip->close();
            @unlink($path);
        }

        return $entries;
    }
}
