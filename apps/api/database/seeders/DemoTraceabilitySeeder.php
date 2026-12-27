<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\InspectionResult;
use App\Enums\InspectionType;
use App\Enums\JointStatus;
use App\Enums\JointType;
use App\Enums\WeldingPosition;
use App\Models\Consumable;
use App\Models\Eps;
use App\Models\Equipment;
use App\Models\Inspection;
use App\Models\Inspector;
use App\Models\Joint;
use App\Models\Project;
use App\Models\Rqs;
use App\Models\Tenant;
use App\Models\Welder;
use App\Services\TenantContext;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use RuntimeException;

/**
 * Demo company traceability: joints tied to project, RQS (with legacy welder
 * kept during the transition), EPS (with IEIS from the same project),
 * consumable, equipment, and inspections/NDT consistent with inspector
 * modalities and joint results.
 */
class DemoTraceabilitySeeder extends Seeder
{
    public function run(): void
    {
        $today = Carbon::today();

        app(TenantContext::class)->run(DemoTenantSeeder::TENANT_ID, function () use ($today): void {
            if (! Tenant::query()->whereKey(DemoTenantSeeder::TENANT_ID)->exists()) {
                throw new RuntimeException('Tenant demo não encontrado. Execute DemoTenantSeeder (ou php artisan werp:seed-demo) primeiro.');
            }

            $projects = Project::query()->get()->keyBy('code');
            $welders = Welder::query()->get()->keyBy('sinete');
            $rqs = Rqs::query()->get()->keyBy('sinete');
            $eps = Eps::query()->get()->keyBy('code');
            $consumables = Consumable::query()->get()->keyBy('name');
            $equipments = Equipment::query()->get()->keyBy('serial_number');
            $inspectors = Inspector::query()->get()->keyBy('registration_code');

            $joints = $this->seedJoints($today, $projects, $welders, $rqs, $eps, $consumables, $equipments);
            $this->seedInspections($today, $joints, $inspectors);
        });
    }

    /**
     * @param  Collection<string, Project>  $projects
     * @param  Collection<string, Welder>  $welders
     * @param  Collection<string, Rqs>  $rqs
     * @param  Collection<string, Eps>  $eps
     * @param  Collection<string, Consumable>  $consumables
     * @param  Collection<string, Equipment>  $equipments
     * @return array<string, Joint>
     */
    private function seedJoints(
        Carbon $today,
        Collection $projects,
        Collection $welders,
        Collection $rqs,
        Collection $eps,
        Collection $consumables,
        Collection $equipments,
    ): array {
        $date = static fn (?int $offset): ?string => $offset === null
            ? null
            : $today->copy()->addDays($offset)->toDateString();

        $rows = [
            [
                'project' => 'OS-2026-001', 'code' => 'J-001', 'welder' => 'CES-01', 'eps' => 'EPS-2026-001',
                'joint_type' => JointType::Butt, 'position' => WeldingPosition::G6,
                'consumable' => 'Vareta TIG ER308L 2,4 mm', 'equipment' => 'TIG-2024-0018',
                'weld_date' => -20, 'inspection_date' => -19, 'status' => JointStatus::Approved,
                'notes' => 'Junta de topo em tubulação de 6" — aço inox 304L.',
            ],
            [
                'project' => 'OS-2026-001', 'code' => 'J-002', 'welder' => 'CES-01', 'eps' => 'EPS-2026-001',
                'joint_type' => JointType::Butt, 'position' => WeldingPosition::G6,
                'consumable' => 'Vareta TIG ER308L 2,4 mm', 'equipment' => 'TIG-2024-0018',
                'weld_date' => -12, 'inspection_date' => -11, 'status' => JointStatus::Approved,
                'notes' => 'Junta de topo com passe de raiz TIG e enchimento TIG.',
            ],
            [
                'project' => 'OS-2026-001', 'code' => 'J-003', 'welder' => 'RNC-03', 'eps' => 'EPS-2026-003',
                'joint_type' => JointType::Fillet, 'position' => WeldingPosition::G2,
                'consumable' => 'Eletrodo Revestido E7018', 'equipment' => 'SMAW-2022-0115',
                'weld_date' => -22, 'inspection_date' => -20, 'status' => JointStatus::Rejected,
                'notes' => 'Reprovada em inspeção visual por descontinuidade superficial; retrabalho necessário.',
            ],
            [
                'project' => 'OS-2026-001', 'code' => 'J-004', 'welder' => 'JAF-02', 'eps' => 'EPS-2026-002',
                'joint_type' => JointType::Tee, 'position' => WeldingPosition::G3,
                'consumable' => 'Arame MIG ER70S-6 1,2 mm', 'equipment' => 'MIG-2023-0074',
                'weld_date' => -5, 'inspection_date' => null, 'status' => JointStatus::Welded,
                'notes' => 'Junta soldada aguardando inspeção por ultrassom.',
            ],
            [
                'project' => 'OS-2026-002', 'code' => 'J-001', 'welder' => 'CES-01', 'eps' => 'EPS-2026-001',
                'joint_type' => JointType::Butt, 'position' => WeldingPosition::G3,
                'consumable' => 'Vareta TIG ER308L 2,4 mm', 'equipment' => 'TIG-2024-0018',
                'weld_date' => -25, 'inspection_date' => -23, 'status' => JointStatus::Approved,
                'notes' => 'Solda de topo de tubo em espelho do trocador E-201.',
            ],
            [
                'project' => 'OS-2026-002', 'code' => 'J-002', 'welder' => 'CES-01', 'eps' => 'EPS-2026-001',
                'joint_type' => JointType::Butt, 'position' => WeldingPosition::G3,
                'consumable' => 'Vareta TIG ER308L 2,4 mm', 'equipment' => 'TIG-2024-0018',
                'weld_date' => -18, 'inspection_date' => -17, 'status' => JointStatus::Approved,
                'notes' => 'Junta de topo do feixe tubular do trocador E-202.',
            ],
            [
                'project' => 'OS-2026-002', 'code' => 'J-003', 'welder' => 'JAF-02', 'eps' => 'EPS-2026-002',
                'joint_type' => JointType::Fillet, 'position' => WeldingPosition::G2,
                'consumable' => 'Arame MIG ER70S-6 1,2 mm', 'equipment' => 'MIG-2023-0074',
                'weld_date' => -10, 'inspection_date' => -9, 'status' => JointStatus::Approved,
                'notes' => 'Solda de reforço em berço do trocador.',
            ],
            [
                'project' => 'OS-2026-002', 'code' => 'J-004', 'welder' => 'JAF-02', 'eps' => 'EPS-2026-002',
                'joint_type' => JointType::Fillet, 'position' => WeldingPosition::G3,
                'consumable' => 'Arame MIG ER70S-6 1,2 mm', 'equipment' => 'MIG-2023-0074',
                'weld_date' => -2, 'inspection_date' => 0, 'status' => JointStatus::Welded,
                'notes' => 'Ensaio de partículas magnéticas realizado; aguardando emissão do laudo.',
            ],
            [
                'project' => 'OS-2026-002', 'code' => 'J-005', 'welder' => 'CES-01', 'eps' => 'EPS-2026-001',
                'joint_type' => JointType::Butt, 'position' => WeldingPosition::G6,
                'consumable' => null, 'equipment' => null,
                'weld_date' => null, 'inspection_date' => null, 'status' => JointStatus::Pending,
                'notes' => 'Junta planejada — aguardando liberação da frente de serviço.',
            ],
            [
                'project' => 'OS-2026-003', 'code' => 'J-001', 'welder' => 'JAF-02', 'eps' => 'EPS-2026-002',
                'joint_type' => JointType::Butt, 'position' => WeldingPosition::G2,
                'consumable' => 'Arame MIG ER70S-6 1,2 mm', 'equipment' => 'MIG-2023-0074',
                'weld_date' => -55, 'inspection_date' => -54, 'status' => JointStatus::Approved,
                'notes' => 'Última junta executada antes da parada programada.',
            ],
            [
                'project' => 'OS-2026-003', 'code' => 'J-002', 'welder' => 'JAF-02', 'eps' => 'EPS-2026-002',
                'joint_type' => JointType::Fillet, 'position' => WeldingPosition::G3,
                'consumable' => null, 'equipment' => null,
                'weld_date' => null, 'inspection_date' => null, 'status' => JointStatus::Pending,
                'notes' => 'Pendente de liberação para a parada programada.',
            ],
            [
                'project' => 'OS-2026-004', 'code' => 'J-001', 'welder' => 'JAF-02', 'eps' => 'EPS-2026-002',
                'joint_type' => JointType::Butt, 'position' => WeldingPosition::G2,
                'consumable' => 'Arame MIG ER70S-6 1,2 mm', 'equipment' => 'MIG-2023-0074',
                'weld_date' => -90, 'inspection_date' => -89, 'status' => JointStatus::Approved,
                'notes' => 'Junta de topo da linha de vapor — Fase 1.',
            ],
            [
                'project' => 'OS-2026-004', 'code' => 'J-002', 'welder' => 'JAF-02', 'eps' => 'EPS-2026-002',
                'joint_type' => JointType::Fillet, 'position' => WeldingPosition::G3,
                'consumable' => 'Arame MIG ER70S-6 1,2 mm', 'equipment' => 'MIG-2023-0074',
                'weld_date' => -85, 'inspection_date' => -84, 'status' => JointStatus::Approved,
                'notes' => 'Reforço de suporte da tubulação de vapor.',
            ],
        ];

        $joints = [];

        foreach ($rows as $row) {
            $project = $projects->get($row['project']) ?? throw new RuntimeException("Projeto {$row['project']} não encontrado. Execute DemoBaseRegistersSeeder primeiro.");
            $welder = $welders->get($row['welder']) ?? throw new RuntimeException("Soldador {$row['welder']} não encontrado. Execute DemoBaseRegistersSeeder primeiro.");
            $rqsModel = $rqs->get($row['welder']) ?? throw new RuntimeException("RQS do soldador {$row['welder']} não encontrada. Execute DemoTechnicalDocumentsSeeder primeiro.");
            $epsModel = $eps->get($row['eps']) ?? throw new RuntimeException("EPS {$row['eps']} não encontrada. Execute DemoTechnicalDocumentsSeeder primeiro.");
            $consumable = $row['consumable'] === null
                ? null
                : ($consumables->get($row['consumable']) ?? throw new RuntimeException("Consumível {$row['consumable']} não encontrado. Execute DemoBaseRegistersSeeder primeiro."));
            $equipment = $row['equipment'] === null
                ? null
                : ($equipments->get($row['equipment']) ?? throw new RuntimeException("Equipamento {$row['equipment']} não encontrado. Execute DemoBaseRegistersSeeder primeiro."));

            $joint = Joint::query()->updateOrCreate(
                [
                    'tenant_id' => DemoTenantSeeder::TENANT_ID,
                    'project_id' => $project->id,
                    'code' => $row['code'],
                ],
                [
                    'welder_id' => $welder->id,
                    'rqs_id' => $rqsModel->id,
                    'eps_id' => $epsModel->id,
                    'joint_type' => $row['joint_type'],
                    'position' => $row['position'],
                    'consumable_id' => $consumable?->id,
                    'equipment_id' => $equipment?->id,
                    'weld_date' => $date($row['weld_date']),
                    'inspection_date' => $date($row['inspection_date']),
                    'status' => $row['status'],
                    'notes' => $row['notes'],
                ]
            );

            $joints["{$row['project']}|{$row['code']}"] = $joint;
        }

        return $joints;
    }

    /**
     * @param  array<string, Joint>  $joints
     * @param  Collection<string, Inspector>  $inspectors
     */
    private function seedInspections(Carbon $today, array $joints, Collection $inspectors): void
    {
        $date = static fn (int $offset): string => $today->copy()->addDays($offset)->toDateString();

        $rows = [
            ['joint' => 'OS-2026-001|J-001', 'inspector' => 'SNQC-2-RX-0451', 'type' => InspectionType::Rx, 'code' => 'LAU-2026-001', 'inspection_date' => -19, 'result' => InspectionResult::Approved, 'notes' => 'Laudo radiográfico aprovado sem indicações.'],
            ['joint' => 'OS-2026-001|J-001', 'inspector' => 'SNQC-3-VT-0102', 'type' => InspectionType::Vt, 'code' => 'LAU-2026-002', 'inspection_date' => -19, 'result' => InspectionResult::Approved, 'notes' => 'Inspeção visual aprovada — cordão uniforme.'],
            ['joint' => 'OS-2026-001|J-002', 'inspector' => 'SNQC-2-RX-0451', 'type' => InspectionType::Rx, 'code' => 'LAU-2026-003', 'inspection_date' => -11, 'result' => InspectionResult::Approved, 'notes' => 'Laudo radiográfico aprovado.'],
            ['joint' => 'OS-2026-001|J-002', 'inspector' => 'SNQC-3-VT-0102', 'type' => InspectionType::Vt, 'code' => 'LAU-2026-004', 'inspection_date' => -11, 'result' => InspectionResult::Approved, 'notes' => 'Inspeção visual aprovada.'],
            ['joint' => 'OS-2026-001|J-003', 'inspector' => 'SNQC-3-VT-0102', 'type' => InspectionType::Vt, 'code' => 'LAU-2026-005', 'inspection_date' => -20, 'result' => InspectionResult::Rejected, 'notes' => 'Descontinuidade superficial identificada na raiz do cordão.'],
            ['joint' => 'OS-2026-002|J-001', 'inspector' => 'SNQC-2-US-0388', 'type' => InspectionType::Us, 'code' => 'LAU-2026-006', 'inspection_date' => -24, 'result' => InspectionResult::Approved, 'notes' => 'Ultrassom aprovado — sem descontinuidades detectadas.'],
            ['joint' => 'OS-2026-002|J-001', 'inspector' => 'SNQC-2-RX-0451', 'type' => InspectionType::Rx, 'code' => 'LAU-2026-007', 'inspection_date' => -23, 'result' => InspectionResult::Approved, 'notes' => 'Laudo radiográfico aprovado.'],
            ['joint' => 'OS-2026-002|J-002', 'inspector' => 'SNQC-2-RX-0451', 'type' => InspectionType::Rx, 'code' => 'LAU-2026-008', 'inspection_date' => -17, 'result' => InspectionResult::Approved, 'notes' => 'Laudo radiográfico aprovado.'],
            ['joint' => 'OS-2026-002|J-003', 'inspector' => 'SNQC-2-PM-0310', 'type' => InspectionType::Pm, 'code' => 'LAU-2026-009', 'inspection_date' => -9, 'result' => InspectionResult::Approved, 'notes' => 'Partículas magnéticas aprovadas.'],
            ['joint' => 'OS-2026-002|J-003', 'inspector' => 'SNQC-3-VT-0102', 'type' => InspectionType::Vt, 'code' => 'LAU-2026-010', 'inspection_date' => -9, 'result' => InspectionResult::Approved, 'notes' => 'Inspeção visual aprovada.'],
            ['joint' => 'OS-2026-002|J-004', 'inspector' => 'SNQC-2-PM-0310', 'type' => InspectionType::Pm, 'code' => 'LAU-2026-011', 'inspection_date' => 0, 'result' => InspectionResult::Pending, 'notes' => 'Ensaio realizado; aguardando emissão do laudo.'],
            ['joint' => 'OS-2026-003|J-001', 'inspector' => 'SNQC-3-VT-0102', 'type' => InspectionType::Vt, 'code' => 'LAU-2026-012', 'inspection_date' => -54, 'result' => InspectionResult::Approved, 'notes' => 'Inspeção visual aprovada.'],
            ['joint' => 'OS-2026-004|J-001', 'inspector' => 'SNQC-3-VT-0102', 'type' => InspectionType::Vt, 'code' => 'LAU-2026-013', 'inspection_date' => -89, 'result' => InspectionResult::Approved, 'notes' => 'Inspeção visual aprovada.'],
            ['joint' => 'OS-2026-004|J-001', 'inspector' => 'SNQC-1-LP-0277', 'type' => InspectionType::Lp, 'code' => 'LAU-2026-014', 'inspection_date' => -89, 'result' => InspectionResult::Approved, 'notes' => 'Líquido penetrante aprovado.'],
            ['joint' => 'OS-2026-004|J-002', 'inspector' => 'SNQC-2-PM-0310', 'type' => InspectionType::Pm, 'code' => 'LAU-2026-015', 'inspection_date' => -84, 'result' => InspectionResult::Approved, 'notes' => 'Partículas magnéticas aprovadas.'],
        ];

        foreach ($rows as $row) {
            $joint = $joints[$row['joint']] ?? throw new RuntimeException("Junta {$row['joint']} não encontrada. Execute a criação de juntas primeiro.");
            $inspector = $inspectors->get($row['inspector']) ?? throw new RuntimeException("Inspetor {$row['inspector']} não encontrado. Execute DemoBaseRegistersSeeder primeiro.");

            Inspection::query()->updateOrCreate(
                [
                    'tenant_id' => DemoTenantSeeder::TENANT_ID,
                    'code' => $row['code'],
                ],
                [
                    'joint_id' => $joint->id,
                    'inspector_id' => $inspector->id,
                    'type' => $row['type'],
                    'inspection_date' => $date($row['inspection_date']),
                    'result' => $row['result'],
                    'notes' => $row['notes'],
                ]
            );
        }
    }
}
