<?php

declare(strict_types=1);

namespace App\Support\Catalog;

use InvalidArgumentException;

/**
 * Static, official catalog of WERP welding modules.
 *
 * The backend is the source of truth: the front end consumes `GET /api/catalog`
 * and `GET /api/settings/modules` and uses the metadata only to render
 * tables/forms and perform basic validation. Business rules remain in Laravel
 * Form Requests/Services.
 */
final class ModuleCatalog
{
    /**
     * @var list<ModuleDefinition>
     */
    private array $modules;

    /**
     * @var array<string, ModuleDefinition>
     */
    private array $modulesByKey = [];

    public function __construct()
    {
        $this->modules = $this->defineModules();

        foreach ($this->modules as $module) {
            $this->modulesByKey[$module->key->value] = $module;
        }
    }

    /**
     * @return list<ModuleDefinition>
     */
    public function all(): array
    {
        return $this->modules;
    }

    public function get(ModuleKey|string $key): ModuleDefinition
    {
        $value = $key instanceof ModuleKey ? $key->value : $key;

        if (! isset($this->modulesByKey[$value])) {
            throw new InvalidArgumentException(sprintf('Módulo "%s" não existe no catálogo.', $value));
        }

        return $this->modulesByKey[$value];
    }

    public function exists(string $key): bool
    {
        return isset($this->modulesByKey[$key]);
    }

    /**
     * @return list<string>
     */
    public function columnKeys(string $key): array
    {
        return $this->get($key)->columnKeys();
    }

    /**
     * @return list<string>
     */
    public function hideableColumnKeys(string $key): array
    {
        return $this->get($key)->hideableColumnKeys();
    }

    /**
     * @return list<ModuleDefinition>
     */
    private function defineModules(): array
    {
        $processOptions = [
            new ModuleColumnOption('tig', 'TIG'),
            new ModuleColumnOption('mig_mag', 'MIG/MAG'),
            new ModuleColumnOption('er', 'Eletrodo Revestido (ER)'),
            new ModuleColumnOption('fcaw', 'Arame Tubular (FCAW)'),
            new ModuleColumnOption('saw', 'Arco Submerso (SAW)'),
            new ModuleColumnOption('ofw', 'Oxiacetileno (OFW)'),
        ];

        $standardOptions = [
            new ModuleColumnOption('asme_ix', 'ASME IX'),
            new ModuleColumnOption('aws_d1_1', 'AWS D1.1'),
            new ModuleColumnOption('api_1104', 'API 1104'),
            new ModuleColumnOption('iso_9606', 'ISO 9606'),
            new ModuleColumnOption('other', 'Outra'),
        ];

        $positionOptions = [
            new ModuleColumnOption('1g', '1G'),
            new ModuleColumnOption('2g', '2G'),
            new ModuleColumnOption('3g', '3G'),
            new ModuleColumnOption('4g', '4G'),
            new ModuleColumnOption('5g', '5G'),
            new ModuleColumnOption('6g', '6G'),
            new ModuleColumnOption('6gr', '6GR'),
        ];

        $inspectionTypeOptions = [
            new ModuleColumnOption('evs', 'EVS — Exame Visual'),
            new ModuleColumnOption('lp', 'LP — Líquido Penetrante'),
            new ModuleColumnOption('pm', 'PM — Partícula Magnética'),
            new ModuleColumnOption('us', 'US — Ultrassom'),
            new ModuleColumnOption('rx', 'RX — Radiografia'),
            new ModuleColumnOption('vt', 'VT — Teste Visual'),
        ];

        $recordStatusOptions = [
            new ModuleColumnOption('active', 'Ativo'),
            new ModuleColumnOption('expired', 'Vencido'),
            new ModuleColumnOption('inactive', 'Inativo'),
        ];

        $documentStatusOptions = [
            new ModuleColumnOption('active', 'Ativo'),
            new ModuleColumnOption('superseded', 'Substituído'),
            new ModuleColumnOption('archived', 'Arquivado'),
        ];

        return [
            new ModuleDefinition(
                key: ModuleKey::Companies,
                label: 'Empresas',
                singularLabel: 'Empresa',
                description: 'Clientes, fornecedores e parceiros.',
                icon: 'building-2',
                apiEndpoint: 'companies',
                filesFolder: 'Empresas',
                sortableColumns: ['name', 'type', 'document', 'created_at', 'updated_at'],
                filterableColumns: ['type'],
                columns: [
                    ModuleColumnDefinition::select('type', 'Tipo', [
                        new ModuleColumnOption('customer', 'Cliente'),
                        new ModuleColumnOption('supplier', 'Fornecedor'),
                        new ModuleColumnOption('partner', 'Parceiro'),
                    ], required: true),
                    ModuleColumnDefinition::text('name', 'Nome / Razão social', required: true),
                    ModuleColumnDefinition::text('document', 'CNPJ / Documento'),
                    ModuleColumnDefinition::text('contact_name', 'Contato'),
                    ModuleColumnDefinition::text('email', 'E-mail'),
                    ModuleColumnDefinition::text('phone', 'Telefone'),
                    ModuleColumnDefinition::textarea('address', 'Endereço'),
                    ModuleColumnDefinition::textarea('notes', 'Observações', defaultHidden: true),
                ],
            ),
            new ModuleDefinition(
                key: ModuleKey::Projects,
                label: 'Projetos / OS',
                singularLabel: 'Projeto',
                description: 'Obras, contratos e escopos para geração de Data Book.',
                icon: 'folder-kanban',
                apiEndpoint: 'projects',
                filesFolder: 'Projetos',
                sortableColumns: ['code', 'name', 'status', 'start_date', 'end_date', 'created_at', 'updated_at'],
                filterableColumns: ['status', 'company_id'],
                columns: [
                    ModuleColumnDefinition::text('code', 'Código', required: true),
                    ModuleColumnDefinition::text('name', 'Nome', required: true),
                    ModuleColumnDefinition::select('status', 'Status', [
                        new ModuleColumnOption('planned', 'Planejado'),
                        new ModuleColumnOption('in_progress', 'Em andamento'),
                        new ModuleColumnOption('on_hold', 'Paralisado'),
                        new ModuleColumnOption('completed', 'Concluído'),
                        new ModuleColumnOption('cancelled', 'Cancelado'),
                    ], required: true),
                    ModuleColumnDefinition::reference('company_id', 'Cliente / Empresa', ModuleKey::Companies),
                    ModuleColumnDefinition::date('start_date', 'Data de início'),
                    ModuleColumnDefinition::date('end_date', 'Previsão de término'),
                    ModuleColumnDefinition::textarea('description', 'Descrição'),
                    ModuleColumnDefinition::textarea('notes', 'Observações', defaultHidden: true),
                ],
            ),
            new ModuleDefinition(
                key: ModuleKey::Operational,
                label: 'Operacional',
                singularLabel: 'Operacional',
                description: 'Cadastro de pessoas de apoio operacional, como esmerilhadores, montadores e caldeireiros.',
                icon: 'hard-hat',
                apiEndpoint: 'operational',
                filesFolder: 'Operacional',
                sortableColumns: ['name', 'function', 'registration_code', 'status', 'created_at', 'updated_at'],
                filterableColumns: ['status'],
                columns: [
                    ModuleColumnDefinition::text('name', 'Nome', required: true),
                    ModuleColumnDefinition::text('function', 'Função', required: true),
                    ModuleColumnDefinition::text('registration_code', 'Matrícula'),
                    ModuleColumnDefinition::select('status', 'Status', [
                        new ModuleColumnOption('active', 'Ativo'),
                        new ModuleColumnOption('inactive', 'Inativo'),
                        new ModuleColumnOption('suspended', 'Suspenso'),
                    ]),
                    ModuleColumnDefinition::textarea('notes', 'Observações', defaultHidden: true),
                ],
            ),
            new ModuleDefinition(
                key: ModuleKey::Rqs,
                label: 'RQS',
                singularLabel: 'RQS',
                description: 'Registro de Qualificação de Soldadores com identidade (nome e sinete) e qualificação.',
                icon: 'award',
                apiEndpoint: 'rqs',
                filesFolder: 'RQS',
                sortableColumns: ['welder_name', 'sinete', 'code', 'process', 'standard', 'position', 'issue_date', 'expiration_date', 'status', 'created_at', 'updated_at'],
                filterableColumns: ['status', 'process', 'standard', 'position'],
                columns: [
                    ModuleColumnDefinition::text('welder_name', 'Nome do soldador', required: true),
                    ModuleColumnDefinition::text('sinete', 'Sinete', required: true),
                    ModuleColumnDefinition::text('code', 'Código', required: true),
                    ModuleColumnDefinition::select('process', 'Processo', $processOptions, required: true),
                    ModuleColumnDefinition::select('standard', 'Norma', $standardOptions, required: true),
                    ModuleColumnDefinition::select('position', 'Posição', $positionOptions),
                    ModuleColumnDefinition::text('thickness_range', 'Faixa de espessura'),
                    ModuleColumnDefinition::text('diameter_range', 'Faixa de diâmetro'),
                    ModuleColumnDefinition::date('issue_date', 'Data de emissão', required: true),
                    ModuleColumnDefinition::date('expiration_date', 'Data de validade', required: true),
                    ModuleColumnDefinition::select('status', 'Status', [
                        new ModuleColumnOption('active', 'Ativo'),
                        new ModuleColumnOption('expired', 'Vencido'),
                        new ModuleColumnOption('suspended', 'Suspenso'),
                    ]),
                    ModuleColumnDefinition::textarea('notes', 'Observações', defaultHidden: true),
                ],
            ),
            new ModuleDefinition(
                key: ModuleKey::Inspectors,
                label: 'Inspetores',
                singularLabel: 'Inspetor',
                description: 'Cadastro de inspetores, certificação e validade.',
                icon: 'search-check',
                apiEndpoint: 'inspectors',
                filesFolder: 'Inspetores',
                sortableColumns: ['name', 'certification_level', 'modality', 'registration_code', 'expiration_date', 'status', 'created_at', 'updated_at'],
                filterableColumns: ['status', 'certification_level', 'modality'],
                columns: [
                    ModuleColumnDefinition::text('name', 'Nome', required: true),
                    ModuleColumnDefinition::select('certification_level', 'Nível de certificação', [
                        new ModuleColumnOption('level_1', 'Nível I'),
                        new ModuleColumnOption('level_2', 'Nível II'),
                        new ModuleColumnOption('level_3', 'Nível III'),
                    ], required: true),
                    ModuleColumnDefinition::select('modality', 'Modalidade', $inspectionTypeOptions),
                    ModuleColumnDefinition::text('registration_code', 'Registro / Certificado'),
                    ModuleColumnDefinition::date('expiration_date', 'Data de validade', required: true),
                    ModuleColumnDefinition::select('status', 'Status', $recordStatusOptions),
                    ModuleColumnDefinition::textarea('notes', 'Observações', defaultHidden: true),
                ],
            ),
            new ModuleDefinition(
                key: ModuleKey::Equipments,
                label: 'Equipamentos',
                singularLabel: 'Equipamento',
                description: 'Máquinas de solda, estufas e instrumentos com controle de calibração.',
                icon: 'wrench',
                apiEndpoint: 'equipments',
                filesFolder: 'Equipamentos',
                sortableColumns: ['name', 'type', 'serial_number', 'manufacturer', 'model', 'last_calibration_date', 'calibration_expiration_date', 'status', 'created_at', 'updated_at'],
                filterableColumns: ['status', 'type'],
                columns: [
                    ModuleColumnDefinition::text('name', 'Nome / Identificação', required: true),
                    ModuleColumnDefinition::select('type', 'Tipo', [
                        new ModuleColumnOption('welding_machine', 'Máquina de solda'),
                        new ModuleColumnOption('oven', 'Estufa'),
                        new ModuleColumnOption('instrument', 'Instrumento'),
                        new ModuleColumnOption('other', 'Outro'),
                    ], required: true),
                    ModuleColumnDefinition::text('serial_number', 'Número de série', required: true),
                    ModuleColumnDefinition::text('manufacturer', 'Fabricante'),
                    ModuleColumnDefinition::text('model', 'Modelo'),
                    ModuleColumnDefinition::date('last_calibration_date', 'Última calibração'),
                    ModuleColumnDefinition::date('calibration_expiration_date', 'Validade da calibração'),
                    ModuleColumnDefinition::select('status', 'Status', [
                        new ModuleColumnOption('active', 'Ativo'),
                        new ModuleColumnOption('maintenance', 'Em manutenção'),
                        new ModuleColumnOption('inactive', 'Inativo'),
                    ]),
                    ModuleColumnDefinition::textarea('notes', 'Observações', defaultHidden: true),
                ],
            ),
            new ModuleDefinition(
                key: ModuleKey::Consumables,
                label: 'Consumíveis',
                singularLabel: 'Consumível',
                description: 'Eletrodos, arames e gases com classificação AWS, lote e certificado.',
                icon: 'package',
                apiEndpoint: 'consumables',
                filesFolder: 'Consumíveis',
                sortableColumns: ['name', 'type', 'aws_classification', 'batch_number', 'certificate_number', 'expiration_date', 'status', 'created_at', 'updated_at'],
                filterableColumns: ['status', 'type'],
                columns: [
                    ModuleColumnDefinition::text('name', 'Nome / Descrição', required: true),
                    ModuleColumnDefinition::select('type', 'Tipo', [
                        new ModuleColumnOption('electrode', 'Eletrodo'),
                        new ModuleColumnOption('wire', 'Arame'),
                        new ModuleColumnOption('gas', 'Gás'),
                        new ModuleColumnOption('other', 'Outro'),
                    ], required: true),
                    ModuleColumnDefinition::text('aws_classification', 'Classificação AWS'),
                    ModuleColumnDefinition::text('batch_number', 'Lote'),
                    ModuleColumnDefinition::text('certificate_number', 'Certificado'),
                    ModuleColumnDefinition::date('expiration_date', 'Data de validade'),
                    ModuleColumnDefinition::select('status', 'Status', [
                        new ModuleColumnOption('available', 'Disponível'),
                        new ModuleColumnOption('consumed', 'Consumido'),
                        new ModuleColumnOption('expired', 'Vencido'),
                    ]),
                    ModuleColumnDefinition::textarea('notes', 'Observações', defaultHidden: true),
                ],
            ),
            new ModuleDefinition(
                key: ModuleKey::Rqps,
                label: 'RQPS',
                singularLabel: 'RQPS',
                description: 'Registro da Qualificação de Procedimento de Soldagem.',
                icon: 'file-text',
                apiEndpoint: 'rqps',
                filesFolder: 'RQPS',
                sortableColumns: ['code', 'title', 'process', 'standard', 'revision', 'issue_date', 'expiration_date', 'status', 'created_at', 'updated_at'],
                filterableColumns: ['status', 'process', 'standard'],
                columns: [
                    ModuleColumnDefinition::text('code', 'Código', required: true),
                    ModuleColumnDefinition::text('title', 'Título', required: true),
                    ModuleColumnDefinition::select('process', 'Processo', $processOptions, required: true),
                    ModuleColumnDefinition::select('standard', 'Norma', $standardOptions),
                    ModuleColumnDefinition::text('thickness_range', 'Faixa de espessura'),
                    ModuleColumnDefinition::text('revision', 'Revisão'),
                    ModuleColumnDefinition::date('issue_date', 'Data de emissão', required: true),
                    ModuleColumnDefinition::date('expiration_date', 'Data de validade'),
                    ModuleColumnDefinition::select('status', 'Status', $documentStatusOptions),
                    ModuleColumnDefinition::textarea('notes', 'Observações', defaultHidden: true),
                ],
            ),
            new ModuleDefinition(
                key: ModuleKey::Eps,
                label: 'EPS',
                singularLabel: 'EPS',
                description: 'Especificação de Procedimento de Soldagem vinculada à RQPS.',
                icon: 'file-cog',
                apiEndpoint: 'eps',
                filesFolder: 'EPS',
                sortableColumns: ['rqps_id', 'code', 'revision', 'process', 'status', 'created_at', 'updated_at'],
                filterableColumns: ['rqps_id', 'status', 'process'],
                columns: [
                    ModuleColumnDefinition::reference('rqps_id', 'RQPS', ModuleKey::Rqps, required: true),
                    ModuleColumnDefinition::text('code', 'Código', required: true),
                    ModuleColumnDefinition::text('revision', 'Revisão', required: true),
                    ModuleColumnDefinition::select('process', 'Processo', $processOptions, required: true),
                    ModuleColumnDefinition::textarea('description', 'Descrição'),
                    ModuleColumnDefinition::textarea('essential_parameters', 'Parâmetros essenciais'),
                    ModuleColumnDefinition::select('status', 'Status', $documentStatusOptions),
                    ModuleColumnDefinition::textarea('notes', 'Observações', defaultHidden: true),
                ],
            ),
            new ModuleDefinition(
                key: ModuleKey::Ieis,
                label: 'IEIS',
                singularLabel: 'IEIS',
                description: 'Instrução de Execução e Inspeção de Soldagem vinculada à EPS e ao projeto.',
                icon: 'file-check',
                apiEndpoint: 'ieis',
                filesFolder: 'IEIS',
                sortableColumns: ['eps_id', 'project_id', 'code', 'revision', 'status', 'created_at', 'updated_at'],
                filterableColumns: ['eps_id', 'project_id', 'status'],
                columns: [
                    ModuleColumnDefinition::reference('eps_id', 'EPS', ModuleKey::Eps, required: true),
                    ModuleColumnDefinition::reference('project_id', 'Projeto', ModuleKey::Projects, required: true),
                    ModuleColumnDefinition::text('code', 'Código', required: true),
                    ModuleColumnDefinition::text('revision', 'Revisão', required: true),
                    ModuleColumnDefinition::textarea('description', 'Descrição'),
                    ModuleColumnDefinition::select('status', 'Status', $documentStatusOptions),
                    ModuleColumnDefinition::textarea('notes', 'Observações', defaultHidden: true),
                ],
            ),
            new ModuleDefinition(
                key: ModuleKey::Joints,
                label: 'Juntas / Mapa de Solda',
                singularLabel: 'Junta',
                description: 'Rastreabilidade da junta: projeto, RQS/soldador, EPS, consumível e equipamento.',
                icon: 'git-branch',
                apiEndpoint: 'joints',
                filesFolder: 'Juntas',
                sortableColumns: ['project_id', 'rqs_id', 'eps_id', 'code', 'joint_type', 'position', 'weld_date', 'inspection_date', 'status', 'created_at', 'updated_at'],
                filterableColumns: ['project_id', 'rqs_id', 'eps_id', 'status'],
                columns: [
                    ModuleColumnDefinition::reference('project_id', 'Projeto', ModuleKey::Projects, required: true),
                    ModuleColumnDefinition::text('code', 'Código da junta', required: true),
                    ModuleColumnDefinition::reference('rqs_id', 'RQS / Soldador', ModuleKey::Rqs, required: true),
                    ModuleColumnDefinition::reference('eps_id', 'EPS', ModuleKey::Eps, required: true),
                    ModuleColumnDefinition::select('joint_type', 'Tipo de junta', [
                        new ModuleColumnOption('butt', 'Topo (butt)'),
                        new ModuleColumnOption('fillet', 'Filete (fillet)'),
                        new ModuleColumnOption('tee', 'Tê (tee)'),
                        new ModuleColumnOption('corner', 'Canto (corner)'),
                        new ModuleColumnOption('lap', 'Sobreposta (lap)'),
                    ]),
                    ModuleColumnDefinition::select('position', 'Posição', $positionOptions),
                    ModuleColumnDefinition::reference('consumable_id', 'Consumível', ModuleKey::Consumables),
                    ModuleColumnDefinition::reference('equipment_id', 'Equipamento', ModuleKey::Equipments),
                    ModuleColumnDefinition::date('weld_date', 'Data de soldagem'),
                    ModuleColumnDefinition::date('inspection_date', 'Data de inspeção'),
                    ModuleColumnDefinition::select('status', 'Status', [
                        new ModuleColumnOption('pending', 'Pendente'),
                        new ModuleColumnOption('welded', 'Soldada'),
                        new ModuleColumnOption('approved', 'Aprovada'),
                        new ModuleColumnOption('rejected', 'Reprovada'),
                    ]),
                    ModuleColumnDefinition::textarea('notes', 'Observações', defaultHidden: true),
                ],
            ),
            new ModuleDefinition(
                key: ModuleKey::Inspections,
                label: 'Inspeções / END',
                singularLabel: 'Inspeção',
                description: 'Laudos de ensaios não destrutivos vinculados à junta e ao inspetor.',
                icon: 'clipboard-check',
                apiEndpoint: 'inspections',
                filesFolder: 'Inspeções',
                sortableColumns: ['joint_id', 'inspector_id', 'type', 'code', 'inspection_date', 'result', 'created_at', 'updated_at'],
                filterableColumns: ['joint_id', 'inspector_id', 'type', 'result'],
                columns: [
                    ModuleColumnDefinition::reference('joint_id', 'Junta', ModuleKey::Joints, required: true),
                    ModuleColumnDefinition::reference('inspector_id', 'Inspetor', ModuleKey::Inspectors, required: true),
                    ModuleColumnDefinition::select('type', 'Tipo de ensaio', $inspectionTypeOptions, required: true),
                    ModuleColumnDefinition::text('code', 'Número do laudo', required: true),
                    ModuleColumnDefinition::date('inspection_date', 'Data da inspeção', required: true),
                    ModuleColumnDefinition::select('result', 'Resultado', [
                        new ModuleColumnOption('approved', 'Aprovado'),
                        new ModuleColumnOption('rejected', 'Reprovado'),
                        new ModuleColumnOption('pending', 'Pendente'),
                    ], required: true),
                    ModuleColumnDefinition::textarea('notes', 'Observações', defaultHidden: true),
                ],
            ),
        ];
    }
}
