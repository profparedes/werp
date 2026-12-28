<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\CompanyType;
use App\Enums\ConsumableStatus;
use App\Enums\ConsumableType;
use App\Enums\EquipmentStatus;
use App\Enums\EquipmentType;
use App\Enums\InspectionType;
use App\Enums\InspectorCertificationLevel;
use App\Enums\InspectorStatus;
use App\Enums\OperationalStatus;
use App\Enums\ProjectStatus;
use App\Models\Company;
use App\Models\Consumable;
use App\Models\Equipment;
use App\Models\Inspector;
use App\Models\Operational;
use App\Models\Project;
use App\Models\Tenant;
use App\Services\TenantContext;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use RuntimeException;

/**
 * Demo company base records (companies, projects, operational, inspectors,
 * equipment, and consumables), idempotent by natural keys within the demo tenant.
 */
class DemoBaseRegistersSeeder extends Seeder
{
    public function run(): void
    {
        $today = Carbon::today();

        app(TenantContext::class)->run(DemoTenantSeeder::TENANT_ID, function () use ($today): void {
            if (! Tenant::query()->whereKey(DemoTenantSeeder::TENANT_ID)->exists()) {
                throw new RuntimeException('Tenant demo não encontrado. Execute DemoTenantSeeder (ou php artisan werp:seed-demo) primeiro.');
            }

            $this->seedCompanies();
            $companies = Company::query()->get()->keyBy('name');
            $this->seedProjects($today, $companies);
            $this->seedOperational();
            $this->seedInspectors($today);
            $this->seedEquipments($today);
            $this->seedConsumables($today);
        });
    }

    private function seedCompanies(): void
    {
        $rows = [
            [
                'type' => CompanyType::Customer,
                'name' => 'Petroquímica Atlântico S.A.',
                'document' => '12.345.678/0001-90',
                'contact_name' => 'Fernanda Alves',
                'email' => 'contato@petroatlantico.example',
                'phone' => '+55 21 3030-1100',
                'address' => 'Rodovia BR-101, km 42, Itaboraí - RJ',
                'notes' => 'Cliente principal — contrato de montagem industrial.',
            ],
            [
                'type' => CompanyType::Customer,
                'name' => 'Energia Sul Geração Ltda.',
                'document' => '23.456.789/0001-01',
                'contact_name' => 'Bruno Carvalho',
                'email' => 'compras@energiasul.example',
                'phone' => '+55 51 3210-4400',
                'address' => 'Av. das Turbinas, 850, Porto Alegre - RS',
                'notes' => 'Usina termelétrica — parada programada anual.',
            ],
            [
                'type' => CompanyType::Customer,
                'name' => 'Caldeiraria Serra Azul Ltda.',
                'document' => '34.567.890/0001-12',
                'contact_name' => 'Patrícia Gomes',
                'email' => 'engenharia@serraazul.example',
                'phone' => '+55 31 3400-2200',
                'address' => 'Distrito Industrial, 120, Betim - MG',
                'notes' => 'Fabricação de vasos e trocadores de calor.',
            ],
            [
                'type' => CompanyType::Supplier,
                'name' => 'Aços e Ligas do Vale S.A.',
                'document' => '45.678.901/0001-23',
                'contact_name' => 'Marcos Teixeira',
                'email' => 'vendas@acosdovale.example',
                'phone' => '+55 12 3900-3300',
                'address' => 'Rodovia Presidente Dutra, km 120, São José dos Campos - SP',
                'notes' => 'Fornecedor homologado de consumíveis e chapas.',
            ],
            [
                'type' => CompanyType::Partner,
                'name' => 'Instituto de Inspeção Industrial',
                'document' => '56.789.012/0001-34',
                'contact_name' => 'Dra. Helena Martins',
                'email' => 'operacoes@iii.example',
                'phone' => '+55 11 4002-8922',
                'address' => 'Rua da Qualidade, 45, São Paulo - SP',
                'notes' => 'Parceiro para ensaios não destrutivos especiais.',
            ],
        ];

        foreach ($rows as $row) {
            Company::query()->updateOrCreate(
                [
                    'tenant_id' => DemoTenantSeeder::TENANT_ID,
                    'name' => $row['name'],
                ],
                $row
            );
        }
    }

    /**
     * @param  Collection<string, Company>  $companies
     */
    private function seedProjects(Carbon $today, Collection $companies): void
    {
        $date = static fn (int $offset): string => $today->copy()->addDays($offset)->toDateString();

        $rows = [
            [
                'code' => 'OS-2026-001',
                'name' => 'Montagem da UPE-2 — Unidade de Processamento de Gás',
                'company_name' => 'Petroquímica Atlântico S.A.',
                'status' => ProjectStatus::InProgress,
                'start_date' => $date(-90),
                'end_date' => $date(120),
                'description' => 'Montagem eletromecânica das linhas de processo e interligações.',
                'notes' => 'Pico de soldagem previsto para o 2º trimestre.',
            ],
            [
                'code' => 'OS-2026-002',
                'name' => 'Fabricação de Trocadores de Calor',
                'company_name' => 'Caldeiraria Serra Azul Ltda.',
                'status' => ProjectStatus::InProgress,
                'start_date' => $date(-60),
                'end_date' => $date(75),
                'description' => 'Fabricação e soldagem de feixes tubulares e carretéis.',
                'notes' => 'Inspeção RX em 100% das juntas de topo.',
            ],
            [
                'code' => 'OS-2026-003',
                'name' => 'Parada Programada — UTG Norte',
                'company_name' => 'Energia Sul Geração Ltda.',
                'status' => ProjectStatus::OnHold,
                'start_date' => $date(30),
                'end_date' => $date(50),
                'description' => 'Manutenção corretiva da linha de vapor durante parada da planta.',
                'notes' => 'Aguardando liberação da contratante.',
            ],
            [
                'code' => 'OS-2026-004',
                'name' => 'Expansão da Linha de Vapor — Fase 1',
                'company_name' => 'Energia Sul Geração Ltda.',
                'status' => ProjectStatus::Completed,
                'start_date' => $date(-180),
                'end_date' => $date(-20),
                'description' => 'Substituição de trechos de tubulação e instalação de válvulas.',
                'notes' => 'Data Book entregue ao cliente.',
            ],
        ];

        foreach ($rows as $row) {
            $company = $companies->get($row['company_name']);

            Project::query()->updateOrCreate(
                [
                    'tenant_id' => DemoTenantSeeder::TENANT_ID,
                    'code' => $row['code'],
                ],
                [
                    'company_id' => $company?->id,
                    'name' => $row['name'],
                    'status' => $row['status'],
                    'start_date' => $row['start_date'],
                    'end_date' => $row['end_date'],
                    'description' => $row['description'],
                    'notes' => $row['notes'],
                ]
            );
        }
    }

    private function seedOperational(): void
    {
        $rows = [
            [
                'name' => 'Carlos Eduardo Silva',
                'function' => 'Esmerilhador',
                'registration_code' => 'MAT-1042',
                'status' => OperationalStatus::Active,
                'notes' => 'Apoio de esmerilhamento e acabamento em soldas de tubulação.',
            ],
            [
                'name' => 'José Antônio Ferreira',
                'function' => 'Montador',
                'registration_code' => 'MAT-1087',
                'status' => OperationalStatus::Active,
                'notes' => 'Montagem e alinhamento de tubulações e suportes.',
            ],
            [
                'name' => 'Rafaela Nunes Costa',
                'function' => 'Caldeireira',
                'registration_code' => 'MAT-1123',
                'status' => OperationalStatus::Active,
                'notes' => 'Caldeiraria leve e preparação de peças para soldagem.',
            ],
            [
                'name' => 'Marcos Paulo Oliveira',
                'function' => 'Ajudante de Produção',
                'registration_code' => 'MAT-0998',
                'status' => OperationalStatus::Suspended,
                'notes' => 'Afastado temporariamente aguardando treinamento de segurança.',
            ],
            [
                'name' => 'Luciana Batista Rocha',
                'function' => 'Operador de Máquina',
                'registration_code' => 'MAT-1155',
                'status' => OperationalStatus::Inactive,
                'notes' => 'Desligada em novembro/2026.',
            ],
        ];

        foreach ($rows as $row) {
            Operational::query()->updateOrCreate(
                [
                    'tenant_id' => DemoTenantSeeder::TENANT_ID,
                    'name' => $row['name'],
                ],
                [
                    'function' => $row['function'],
                    'registration_code' => $row['registration_code'],
                    'status' => $row['status'],
                    'notes' => $row['notes'],
                ]
            );
        }
    }

    private function seedInspectors(Carbon $today): void
    {
        $date = static fn (int $offset): string => $today->copy()->addDays($offset)->toDateString();

        $rows = [
            [
                'registration_code' => 'SNQC-2-RX-0451',
                'name' => 'Camila Rocha',
                'certification_level' => InspectorCertificationLevel::Level2,
                'modality' => InspectionType::Rx,
                'expiration_date' => $date(240),
                'status' => InspectorStatus::Active,
                'notes' => 'Inspeção por radiografia — nível 2.',
            ],
            [
                'registration_code' => 'SNQC-2-US-0388',
                'name' => 'Diego Almeida',
                'certification_level' => InspectorCertificationLevel::Level2,
                'modality' => InspectionType::Us,
                'expiration_date' => $date(14),
                'status' => InspectorStatus::Active,
                'notes' => 'Ultrassom convencional — certificação a renovar.',
            ],
            [
                'registration_code' => 'SNQC-3-VT-0102',
                'name' => 'Patrícia Lopes',
                'certification_level' => InspectorCertificationLevel::Level3,
                'modality' => InspectionType::Vt,
                'expiration_date' => $date(400),
                'status' => InspectorStatus::Active,
                'notes' => 'Inspetora sênior — inspeção visual e supervisão.',
            ],
            [
                'registration_code' => 'SNQC-1-LP-0277',
                'name' => 'Roberto Campos',
                'certification_level' => InspectorCertificationLevel::Level1,
                'modality' => InspectionType::Lp,
                'expiration_date' => $date(-20),
                'status' => InspectorStatus::Expired,
                'notes' => 'Certificação vencida — pendente de recertificação.',
            ],
            [
                'registration_code' => 'SNQC-2-PM-0310',
                'name' => 'Fernanda Dias',
                'certification_level' => InspectorCertificationLevel::Level2,
                'modality' => InspectionType::Pm,
                'expiration_date' => $date(300),
                'status' => InspectorStatus::Active,
                'notes' => 'Ensaios por partículas magnéticas.',
            ],
        ];

        foreach ($rows as $row) {
            Inspector::query()->updateOrCreate(
                [
                    'tenant_id' => DemoTenantSeeder::TENANT_ID,
                    'registration_code' => $row['registration_code'],
                ],
                [
                    'name' => $row['name'],
                    'certification_level' => $row['certification_level'],
                    'modality' => $row['modality'],
                    'expiration_date' => $row['expiration_date'],
                    'status' => $row['status'],
                    'notes' => $row['notes'],
                ]
            );
        }
    }

    private function seedEquipments(Carbon $today): void
    {
        $date = static fn (int $offset): string => $today->copy()->addDays($offset)->toDateString();

        $rows = [
            [
                'serial_number' => 'TIG-2024-0018',
                'name' => 'Máquina de Solda TIG 01',
                'type' => EquipmentType::WeldingMachine,
                'manufacturer' => 'ESAB',
                'model' => 'Origo™ Tig 3000i',
                'last_calibration_date' => $date(-150),
                'calibration_expiration_date' => $date(215),
                'status' => EquipmentStatus::Active,
                'notes' => 'Fonte TIG principal para aço inoxidável.',
            ],
            [
                'serial_number' => 'MIG-2023-0074',
                'name' => 'Máquina de Solda MIG/MAG 02',
                'type' => EquipmentType::WeldingMachine,
                'manufacturer' => 'Lincoln Electric',
                'model' => 'Power MIG 360',
                'last_calibration_date' => $date(-330),
                'calibration_expiration_date' => $date(35),
                'status' => EquipmentStatus::Active,
                'notes' => 'Calibração a vencer em menos de 60 dias.',
            ],
            [
                'serial_number' => 'SMAW-2022-0115',
                'name' => 'Máquina de Solda Eletrodo 03',
                'type' => EquipmentType::WeldingMachine,
                'manufacturer' => 'White Martins',
                'model' => 'EMW 300',
                'last_calibration_date' => $date(-380),
                'calibration_expiration_date' => $date(-15),
                'status' => EquipmentStatus::Maintenance,
                'notes' => 'Calibração vencida; enviada para revisão.',
            ],
            [
                'serial_number' => 'EST-2025-0007',
                'name' => 'Estufa de Eletrodos 01',
                'type' => EquipmentType::Oven,
                'manufacturer' => 'UES',
                'model' => 'UT-50',
                'last_calibration_date' => $date(-90),
                'calibration_expiration_date' => $date(275),
                'status' => EquipmentStatus::Active,
                'notes' => 'Armazenamento de eletrodos a 120 °C.',
            ],
            [
                'serial_number' => 'INS-2025-0042',
                'name' => 'Calibrador de Manômetros',
                'type' => EquipmentType::Instrument,
                'manufacturer' => 'Fluke',
                'model' => '700G/10',
                'last_calibration_date' => $date(-200),
                'calibration_expiration_date' => $date(165),
                'status' => EquipmentStatus::Active,
                'notes' => 'Aferição de vazão de gases de proteção.',
            ],
            [
                'serial_number' => 'TIG-2021-0022',
                'name' => 'Máquina de Solda TIG 04',
                'type' => EquipmentType::WeldingMachine,
                'manufacturer' => 'Miller',
                'model' => 'Syncrowave 400',
                'last_calibration_date' => $date(-400),
                'calibration_expiration_date' => $date(-35),
                'status' => EquipmentStatus::Inactive,
                'notes' => 'Equipamento reserva — inativo.',
            ],
        ];

        foreach ($rows as $row) {
            Equipment::query()->updateOrCreate(
                [
                    'tenant_id' => DemoTenantSeeder::TENANT_ID,
                    'serial_number' => $row['serial_number'],
                ],
                [
                    'name' => $row['name'],
                    'type' => $row['type'],
                    'manufacturer' => $row['manufacturer'],
                    'model' => $row['model'],
                    'last_calibration_date' => $row['last_calibration_date'],
                    'calibration_expiration_date' => $row['calibration_expiration_date'],
                    'status' => $row['status'],
                    'notes' => $row['notes'],
                ]
            );
        }
    }

    private function seedConsumables(Carbon $today): void
    {
        $date = static fn (int $offset): string => $today->copy()->addDays($offset)->toDateString();

        $rows = [
            [
                'name' => 'Eletrodo Revestido E7018',
                'type' => ConsumableType::Electrode,
                'aws_classification' => 'E7018',
                'batch_number' => 'LOTE-26A041',
                'certificate_number' => 'CERT-E7018-26A041',
                'expiration_date' => $date(180),
                'status' => ConsumableStatus::Available,
                'notes' => 'Armazenar em estufa a 120 °C.',
            ],
            [
                'name' => 'Arame MIG ER70S-6 1,2 mm',
                'type' => ConsumableType::Wire,
                'aws_classification' => 'ER70S-6',
                'batch_number' => 'LOTE-26B078',
                'certificate_number' => 'CERT-ER70S6-26B078',
                'expiration_date' => $date(300),
                'status' => ConsumableStatus::Available,
                'notes' => 'Bobina de 15 kg — ambiente seco.',
            ],
            [
                'name' => 'Vareta TIG ER308L 2,4 mm',
                'type' => ConsumableType::Wire,
                'aws_classification' => 'ER308L',
                'batch_number' => 'LOTE-26C012',
                'certificate_number' => 'CERT-ER308L-26C012',
                'expiration_date' => $date(25),
                'status' => ConsumableStatus::Available,
                'notes' => 'Aço inox 308L — lote com validade próxima.',
            ],
            [
                'name' => 'Eletrodo E6013',
                'type' => ConsumableType::Electrode,
                'aws_classification' => 'E6013',
                'batch_number' => 'LOTE-25J099',
                'certificate_number' => 'CERT-E6013-25J099',
                'expiration_date' => $date(-18),
                'status' => ConsumableStatus::Expired,
                'notes' => 'Lote vencido — descartar.',
            ],
            [
                'name' => 'Gás de Proteção Argônio 99,99%',
                'type' => ConsumableType::Gas,
                'aws_classification' => null,
                'batch_number' => 'LOTE-GAS-26-004',
                'certificate_number' => null,
                'expiration_date' => $date(400),
                'status' => ConsumableStatus::Available,
                'notes' => 'Cilindro 50 L — pureza 4.8.',
            ],
            [
                'name' => 'Eletrodo E308L-16',
                'type' => ConsumableType::Electrode,
                'aws_classification' => 'E308L-16',
                'batch_number' => 'LOTE-26A055',
                'certificate_number' => 'CERT-E308L16-26A055',
                'expiration_date' => $date(220),
                'status' => ConsumableStatus::Consumed,
                'notes' => 'Lote consumido nas juntas da OS-2026-001.',
            ],
        ];

        foreach ($rows as $row) {
            Consumable::query()->updateOrCreate(
                [
                    'tenant_id' => DemoTenantSeeder::TENANT_ID,
                    'name' => $row['name'],
                    'batch_number' => $row['batch_number'],
                ],
                [
                    'type' => $row['type'],
                    'aws_classification' => $row['aws_classification'],
                    'certificate_number' => $row['certificate_number'],
                    'expiration_date' => $row['expiration_date'],
                    'status' => $row['status'],
                    'notes' => $row['notes'],
                ]
            );
        }
    }
}
