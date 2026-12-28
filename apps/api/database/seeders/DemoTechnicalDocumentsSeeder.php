<?php

declare(strict_types=1);

namespace Database\Seeders;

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
use App\Services\TenantContext;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use RuntimeException;

/**
 * Demo company technical documents: RQS, RQPS, EPS, and IEIS consistent with
 * each other (RQS carries the welder identity; EPS to RQPS; IEIS to EPS and project).
 */
class DemoTechnicalDocumentsSeeder extends Seeder
{
    public function run(): void
    {
        $today = Carbon::today();

        app(TenantContext::class)->run(DemoTenantSeeder::TENANT_ID, function () use ($today): void {
            if (! Tenant::query()->whereKey(DemoTenantSeeder::TENANT_ID)->exists()) {
                throw new RuntimeException('Tenant demo não encontrado. Execute DemoTenantSeeder (ou php artisan werp:seed-demo) primeiro.');
            }

            $this->seedRqs($today);
            $this->seedRqps($today);
            $this->seedEps();
            $this->seedIeis();
        });
    }

    private function seedRqs(Carbon $today): void
    {
        $date = static fn (int $offset): string => $today->copy()->addDays($offset)->toDateString();

        $rows = [
            [
                'code' => 'RQS-2026-001',
                'welder_name' => 'Carlos Eduardo Silva',
                'sinete' => 'CES-01',
                'process' => WeldingProcess::Tig,
                'standard' => WeldingStandard::AsmeIx,
                'position' => WeldingPosition::G6,
                'thickness_range' => '3,0 a 12,7 mm',
                'diameter_range' => '25,4 a 168,3 mm',
                'issue_date' => $date(-200),
                'expiration_date' => $date(165),
                'status' => RqsStatus::Active,
                'notes' => 'Qualificação ASME IX — aço inox austenítico.',
            ],
            [
                'code' => 'RQS-2026-002',
                'welder_name' => 'José Antônio Ferreira',
                'sinete' => 'JAF-02',
                'process' => WeldingProcess::MigMag,
                'standard' => WeldingStandard::AwsD11,
                'position' => WeldingPosition::G3,
                'thickness_range' => '6,0 a 20,0 mm',
                'diameter_range' => 'n/d',
                'issue_date' => $date(-290),
                'expiration_date' => $date(12),
                'status' => RqsStatus::Active,
                'notes' => 'Renovação em andamento — vence em menos de 30 dias.',
            ],
            [
                'code' => 'RQS-2026-003',
                'welder_name' => 'Rafaela Nunes Costa',
                'sinete' => 'RNC-03',
                'process' => WeldingProcess::Er,
                'standard' => WeldingStandard::AsmeIx,
                'position' => WeldingPosition::G6,
                'thickness_range' => '2,5 a 10,0 mm',
                'diameter_range' => '33,4 a 114,3 mm',
                'issue_date' => $date(-300),
                'expiration_date' => $date(90),
                'status' => RqsStatus::Active,
                'notes' => 'Qualificada para eletrodo revestido em tubulações.',
            ],
            [
                'code' => 'RQS-2026-004',
                'welder_name' => 'Marcos Paulo Oliveira',
                'sinete' => 'MPO-04',
                'process' => WeldingProcess::Fcaw,
                'standard' => WeldingStandard::AwsD11,
                'position' => WeldingPosition::G2,
                'thickness_range' => '8,0 a 25,0 mm',
                'diameter_range' => 'n/d',
                'issue_date' => $date(-180),
                'expiration_date' => $date(185),
                'status' => RqsStatus::Suspended,
                'notes' => 'Suspensa até conclusão da reciclagem do soldador.',
            ],
            [
                'code' => 'RQS-2026-005',
                'welder_name' => 'Luciana Batista Rocha',
                'sinete' => 'LBR-05',
                'process' => WeldingProcess::Er,
                'standard' => WeldingStandard::Iso9606,
                'position' => WeldingPosition::G3,
                'thickness_range' => '3,0 a 12,0 mm',
                'diameter_range' => 'n/d',
                'issue_date' => $date(-300),
                'expiration_date' => $date(-25),
                'status' => RqsStatus::Expired,
                'notes' => 'Qualificação vencida.',
            ],
        ];

        foreach ($rows as $row) {
            Rqs::query()->updateOrCreate(
                [
                    'tenant_id' => DemoTenantSeeder::TENANT_ID,
                    'code' => $row['code'],
                ],
                [
                    'welder_name' => $row['welder_name'],
                    'sinete' => $row['sinete'],
                    'process' => $row['process'],
                    'standard' => $row['standard'],
                    'position' => $row['position'],
                    'thickness_range' => $row['thickness_range'],
                    'diameter_range' => $row['diameter_range'],
                    'issue_date' => $row['issue_date'],
                    'expiration_date' => $row['expiration_date'],
                    'status' => $row['status'],
                    'notes' => $row['notes'],
                ]
            );
        }
    }

    private function seedRqps(Carbon $today): void
    {
        $date = static fn (int $offset): string => $today->copy()->addDays($offset)->toDateString();

        $rows = [
            [
                'code' => 'RQPS-2026-001',
                'title' => 'Soldagem TIG de tubulação em aço inoxidável austenítico',
                'process' => WeldingProcess::Tig,
                'standard' => WeldingStandard::AsmeIx,
                'thickness_range' => '3,0 a 12,7 mm',
                'revision' => 'Rev. 2',
                'issue_date' => $date(-160),
                'expiration_date' => $date(205),
                'status' => DocumentStatus::Active,
                'notes' => 'Aprovado por ensaio de tração e dobra; PQR nº 2026-014.',
            ],
            [
                'code' => 'RQPS-2026-002',
                'title' => 'Soldagem MIG/MAG de estruturas em aço carbono',
                'process' => WeldingProcess::MigMag,
                'standard' => WeldingStandard::AwsD11,
                'thickness_range' => '6,0 a 20,0 mm',
                'revision' => 'Rev. 1',
                'issue_date' => $date(-250),
                'expiration_date' => $date(115),
                'status' => DocumentStatus::Active,
                'notes' => 'Procedimento pré-qualificado AWS D1.1.',
            ],
            [
                'code' => 'RQPS-2026-003',
                'title' => 'Soldagem com eletrodo revestido em tubulações de processo',
                'process' => WeldingProcess::Er,
                'standard' => WeldingStandard::AsmeIx,
                'thickness_range' => '2,5 a 10,0 mm',
                'revision' => 'Rev. 0',
                'issue_date' => $date(-400),
                'expiration_date' => $date(-30),
                'status' => DocumentStatus::Superseded,
                'notes' => 'Substituído pela revisão 1.',
            ],
            [
                'code' => 'RQPS-2026-004',
                'title' => 'Soldagem com eletrodo revestido em tubulações de processo',
                'process' => WeldingProcess::Er,
                'standard' => WeldingStandard::AsmeIx,
                'thickness_range' => '2,5 a 10,0 mm',
                'revision' => 'Rev. 1',
                'issue_date' => $date(-31),
                'expiration_date' => $date(330),
                'status' => DocumentStatus::Active,
                'notes' => 'Revisão vigente; anterior arquivada como superseded.',
            ],
        ];

        foreach ($rows as $row) {
            Rqps::query()->updateOrCreate(
                [
                    'tenant_id' => DemoTenantSeeder::TENANT_ID,
                    'code' => $row['code'],
                ],
                [
                    'title' => $row['title'],
                    'process' => $row['process'],
                    'standard' => $row['standard'],
                    'thickness_range' => $row['thickness_range'],
                    'revision' => $row['revision'],
                    'issue_date' => $row['issue_date'],
                    'expiration_date' => $row['expiration_date'],
                    'status' => $row['status'],
                    'notes' => $row['notes'],
                ]
            );
        }
    }

    private function seedEps(): void
    {
        $rqps = Rqps::query()->get()->keyBy('code');

        $rows = [
            [
                'code' => 'EPS-2026-001',
                'rqps' => 'RQPS-2026-001',
                'revision' => 'Rev. 2',
                'process' => WeldingProcess::Tig,
                'description' => 'EPS para soldagem TIG de tubulações em aço inox 304L/316L.',
                'essential_parameters' => "Processo: TIG (GTAW)\nMaterial: Aço inox austenítico\nConsumível: ER308L\nCorrente: CCEN\nPré-aquecimento: não aplicável\nPós-aquecimento: não aplicável\nLimpeza: escovação e acetona",
                'status' => DocumentStatus::Active,
                'notes' => 'Aplicável às linhas de processo da UPE-2 e feixes dos trocadores.',
            ],
            [
                'code' => 'EPS-2026-002',
                'rqps' => 'RQPS-2026-002',
                'revision' => 'Rev. 1',
                'process' => WeldingProcess::MigMag,
                'description' => 'EPS para soldagem MIG/MAG de estruturas e suportes em aço carbono.',
                'essential_parameters' => "Processo: MIG/MAG (GMAW)\nMaterial: Aço carbono ASTM A36\nConsumível: ER70S-6 1,2 mm\nGás: Argônio + CO2 (25%)\nPosições: 1G a 4G",
                'status' => DocumentStatus::Active,
                'notes' => 'Aplicável a estruturas, bases e suportes.',
            ],
            [
                'code' => 'EPS-2026-003',
                'rqps' => 'RQPS-2026-004',
                'revision' => 'Rev. 1',
                'process' => WeldingProcess::Er,
                'description' => 'EPS para soldagem com eletrodo revestido em tubulações de aço carbono.',
                'essential_parameters' => "Processo: Eletrodo revestido (SMAW)\nMaterial: Aço carbono API 5L\nConsumível: E7018\nCorrente: CC+ (eletrodo positivo)\nPosições: 1G, 2G, 5G e 6G",
                'status' => DocumentStatus::Active,
                'notes' => 'Aplicável às interligações de aço carbono.',
            ],
            [
                'code' => 'EPS-2026-004',
                'rqps' => 'RQPS-2026-003',
                'revision' => 'Rev. 0',
                'process' => WeldingProcess::Er,
                'description' => 'EPS anterior para soldagem com eletrodo revestido em tubulações.',
                'essential_parameters' => "Processo: Eletrodo revestido (SMAW)\nMaterial: Aço carbono API 5L\nConsumível: E7018",
                'status' => DocumentStatus::Superseded,
                'notes' => 'Substituída pela EPS-2026-003.',
            ],
        ];

        foreach ($rows as $row) {
            $parent = $rqps->get($row['rqps']);

            Eps::query()->updateOrCreate(
                [
                    'tenant_id' => DemoTenantSeeder::TENANT_ID,
                    'code' => $row['code'],
                ],
                [
                    'rqps_id' => $parent?->id,
                    'revision' => $row['revision'],
                    'process' => $row['process'],
                    'description' => $row['description'],
                    'essential_parameters' => $row['essential_parameters'],
                    'status' => $row['status'],
                    'notes' => $row['notes'],
                ]
            );
        }
    }

    private function seedIeis(): void
    {
        $eps = Eps::query()->get()->keyBy('code');
        $projects = Project::query()->get()->keyBy('code');

        $rows = [
            ['code' => 'IEIS-2026-001', 'eps' => 'EPS-2026-001', 'project' => 'OS-2026-001', 'revision' => 'Rev. 1', 'description' => 'IEIS para montagem TIG das linhas de processo em aço inox da UPE-2.', 'status' => DocumentStatus::Active, 'notes' => 'Revisão vigente.'],
            ['code' => 'IEIS-2026-002', 'eps' => 'EPS-2026-002', 'project' => 'OS-2026-002', 'revision' => 'Rev. 1', 'description' => 'IEIS para soldagem MIG/MAG de estruturas e carretéis.', 'status' => DocumentStatus::Active, 'notes' => 'Revisão vigente.'],
            ['code' => 'IEIS-2026-003', 'eps' => 'EPS-2026-003', 'project' => 'OS-2026-001', 'revision' => 'Rev. 1', 'description' => 'IEIS para soldagem com eletrodo revestido nas interligações de aço carbono.', 'status' => DocumentStatus::Active, 'notes' => 'Revisão vigente.'],
            ['code' => 'IEIS-2026-004', 'eps' => 'EPS-2026-001', 'project' => 'OS-2026-002', 'revision' => 'Rev. 1', 'description' => 'IEIS para feixes tubulares em aço inox dos trocadores de calor.', 'status' => DocumentStatus::Active, 'notes' => 'Revisão vigente.'],
            ['code' => 'IEIS-2026-005', 'eps' => 'EPS-2026-002', 'project' => 'OS-2026-003', 'revision' => 'Rev. 1', 'description' => 'IEIS para manutenção MIG/MAG da linha de vapor.', 'status' => DocumentStatus::Active, 'notes' => 'Aguardando liberação da parada.'],
            ['code' => 'IEIS-2026-006', 'eps' => 'EPS-2026-002', 'project' => 'OS-2026-004', 'revision' => 'Rev. 1', 'description' => 'IEIS para expansão da linha de vapor — Fase 1.', 'status' => DocumentStatus::Archived, 'notes' => 'Arquivada após entrega do Data Book.'],
            ['code' => 'IEIS-2026-007', 'eps' => 'EPS-2026-002', 'project' => 'OS-2026-001', 'revision' => 'Rev. 1', 'description' => 'IEIS para soldagem MIG/MAG de suportes e bases da UPE-2.', 'status' => DocumentStatus::Active, 'notes' => 'Revisão vigente.'],
        ];

        foreach ($rows as $row) {
            $epsModel = $eps->get($row['eps']);
            $project = $projects->get($row['project']);

            Ieis::query()->updateOrCreate(
                [
                    'tenant_id' => DemoTenantSeeder::TENANT_ID,
                    'code' => $row['code'],
                ],
                [
                    'eps_id' => $epsModel?->id,
                    'project_id' => $project?->id,
                    'revision' => $row['revision'],
                    'description' => $row['description'],
                    'status' => $row['status'],
                    'notes' => $row['notes'],
                ]
            );
        }
    }
}
