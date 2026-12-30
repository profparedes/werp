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
     * Definitions are resolved lazily per locale so an instance cached by a
     * long-lived worker (or a cached route controller) never freezes labels
     * in the locale of the first request.
     *
     * @var array<string, list<ModuleDefinition>>
     */
    private array $modulesByLocale = [];

    /**
     * @var array<string, array<string, ModuleDefinition>>
     */
    private array $modulesByKeyByLocale = [];

    /**
     * @return list<ModuleDefinition>
     */
    public function all(): array
    {
        return $this->modulesForCurrentLocale();
    }

    public function get(ModuleKey|string $key): ModuleDefinition
    {
        $value = $key instanceof ModuleKey ? $key->value : $key;
        $modulesByKey = $this->modulesByKeyForCurrentLocale();

        if (! isset($modulesByKey[$value])) {
            throw new InvalidArgumentException(sprintf('Módulo "%s" não existe no catálogo.', $value));
        }

        return $modulesByKey[$value];
    }

    public function exists(string $key): bool
    {
        return isset($this->modulesByKeyForCurrentLocale()[$key]);
    }

    /**
     * @return list<ModuleDefinition>
     */
    private function modulesForCurrentLocale(): array
    {
        $locale = $this->currentLocale();

        if (! isset($this->modulesByLocale[$locale])) {
            $modules = $this->defineModules();
            $byKey = [];

            foreach ($modules as $module) {
                $byKey[$module->key->value] = $module;
            }

            $this->modulesByLocale[$locale] = $modules;
            $this->modulesByKeyByLocale[$locale] = $byKey;
        }

        return $this->modulesByLocale[$locale];
    }

    /**
     * @return array<string, ModuleDefinition>
     */
    private function modulesByKeyForCurrentLocale(): array
    {
        $locale = $this->currentLocale();
        $this->modulesForCurrentLocale();

        return $this->modulesByKeyByLocale[$locale];
    }

    private function currentLocale(): string
    {
        if (function_exists('app')) {
            $app = app();

            if ($app !== null && $app->bound('translator')) {
                return (string) $app->make('translator')->getLocale();
            }
        }

        return 'pt_BR';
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
        $t = static fn (string $key): string => CatalogLabels::get($key);
        $processOptions = [
            new ModuleColumnOption('tig', $t('options_groups.welding_process.tig')),
            new ModuleColumnOption('mig_mag', $t('options_groups.welding_process.mig_mag')),
            new ModuleColumnOption('er', $t('options_groups.welding_process.er')),
            new ModuleColumnOption('fcaw', $t('options_groups.welding_process.fcaw')),
            new ModuleColumnOption('saw', $t('options_groups.welding_process.saw')),
            new ModuleColumnOption('ofw', $t('options_groups.welding_process.ofw')),
        ];

        $standardOptions = [
            new ModuleColumnOption('asme_ix', $t('options_groups.welding_standard.asme_ix')),
            new ModuleColumnOption('aws_d1_1', $t('options_groups.welding_standard.aws_d1_1')),
            new ModuleColumnOption('api_1104', $t('options_groups.welding_standard.api_1104')),
            new ModuleColumnOption('iso_9606', $t('options_groups.welding_standard.iso_9606')),
            new ModuleColumnOption('other', $t('options_groups.welding_standard.other')),
        ];

        $positionOptions = [
            new ModuleColumnOption('1g', $t('options_groups.welding_position.1g')),
            new ModuleColumnOption('2g', $t('options_groups.welding_position.2g')),
            new ModuleColumnOption('3g', $t('options_groups.welding_position.3g')),
            new ModuleColumnOption('4g', $t('options_groups.welding_position.4g')),
            new ModuleColumnOption('5g', $t('options_groups.welding_position.5g')),
            new ModuleColumnOption('6g', $t('options_groups.welding_position.6g')),
            new ModuleColumnOption('6gr', $t('options_groups.welding_position.6gr')),
        ];

        $inspectionTypeOptions = [
            new ModuleColumnOption('evs', $t('options_groups.inspection_type.evs')),
            new ModuleColumnOption('lp', $t('options_groups.inspection_type.lp')),
            new ModuleColumnOption('pm', $t('options_groups.inspection_type.pm')),
            new ModuleColumnOption('us', $t('options_groups.inspection_type.us')),
            new ModuleColumnOption('rx', $t('options_groups.inspection_type.rx')),
            new ModuleColumnOption('vt', $t('options_groups.inspection_type.vt')),
        ];

        $recordStatusOptions = [
            new ModuleColumnOption('active', $t('options_groups.record_status.active')),
            new ModuleColumnOption('expired', $t('options_groups.record_status.expired')),
            new ModuleColumnOption('inactive', $t('options_groups.record_status.inactive')),
        ];

        $documentStatusOptions = [
            new ModuleColumnOption('active', $t('options_groups.document_status.active')),
            new ModuleColumnOption('superseded', $t('options_groups.document_status.superseded')),
            new ModuleColumnOption('archived', $t('options_groups.document_status.archived')),
        ];

        return [
            new ModuleDefinition(
                key: ModuleKey::Companies,
                label: $t('modules.companies.label'),
                singularLabel: $t('modules.companies.singular_label'),
                description: $t('modules.companies.description'),
                icon: 'building-2',
                apiEndpoint: 'companies',
                filesFolder: 'Empresas',
                sortableColumns: ['name', 'type', 'document', 'created_at', 'updated_at'],
                filterableColumns: ['type'],
                columns: [
                    ModuleColumnDefinition::select('type', $t('columns.companies.type'), [
                        new ModuleColumnOption('customer', $t('options.companies.type.customer')),
                        new ModuleColumnOption('supplier', $t('options.companies.type.supplier')),
                        new ModuleColumnOption('partner', $t('options.companies.type.partner')),
                    ], required: true),
                    ModuleColumnDefinition::text('name', $t('columns.companies.name'), required: true),
                    ModuleColumnDefinition::text('document', $t('columns.companies.document')),
                    ModuleColumnDefinition::text('contact_name', $t('columns.companies.contact_name')),
                    ModuleColumnDefinition::text('email', $t('columns.companies.email')),
                    ModuleColumnDefinition::text('phone', $t('columns.companies.phone')),
                    ModuleColumnDefinition::textarea('address', $t('columns.companies.address')),
                    ModuleColumnDefinition::textarea('notes', $t('columns.companies.notes'), defaultHidden: true),
                ],
            ),
            new ModuleDefinition(
                key: ModuleKey::Projects,
                label: $t('modules.projects.label'),
                singularLabel: $t('modules.projects.singular_label'),
                description: $t('modules.projects.description'),
                icon: 'folder-kanban',
                apiEndpoint: 'projects',
                filesFolder: 'Projetos',
                sortableColumns: ['code', 'name', 'status', 'start_date', 'end_date', 'created_at', 'updated_at'],
                filterableColumns: ['status', 'company_id'],
                columns: [
                    ModuleColumnDefinition::text('code', $t('columns.projects.code'), required: true),
                    ModuleColumnDefinition::text('name', $t('columns.projects.name'), required: true),
                    ModuleColumnDefinition::select('status', $t('columns.projects.status'), [
                        new ModuleColumnOption('planned', $t('options.projects.status.planned')),
                        new ModuleColumnOption('in_progress', $t('options.projects.status.in_progress')),
                        new ModuleColumnOption('on_hold', $t('options.projects.status.on_hold')),
                        new ModuleColumnOption('completed', $t('options.projects.status.completed')),
                        new ModuleColumnOption('cancelled', $t('options.projects.status.cancelled')),
                    ], required: true),
                    ModuleColumnDefinition::reference('company_id', $t('columns.projects.company_id'), ModuleKey::Companies),
                    ModuleColumnDefinition::date('start_date', $t('columns.projects.start_date')),
                    ModuleColumnDefinition::date('end_date', $t('columns.projects.end_date')),
                    ModuleColumnDefinition::textarea('description', $t('columns.projects.description')),
                    ModuleColumnDefinition::textarea('notes', $t('columns.projects.notes'), defaultHidden: true),
                ],
            ),
            new ModuleDefinition(
                key: ModuleKey::Operational,
                label: $t('modules.operational.label'),
                singularLabel: $t('modules.operational.singular_label'),
                description: $t('modules.operational.description'),
                icon: 'hard-hat',
                apiEndpoint: 'operational',
                filesFolder: 'Operacional',
                sortableColumns: ['name', 'function', 'registration_code', 'status', 'created_at', 'updated_at'],
                filterableColumns: ['status'],
                columns: [
                    ModuleColumnDefinition::text('name', $t('columns.operational.name'), required: true),
                    ModuleColumnDefinition::text('function', $t('columns.operational.function'), required: true),
                    ModuleColumnDefinition::text('registration_code', $t('columns.operational.registration_code')),
                    ModuleColumnDefinition::select('status', $t('columns.operational.status'), [
                        new ModuleColumnOption('active', $t('options.operational.status.active')),
                        new ModuleColumnOption('inactive', $t('options.operational.status.inactive')),
                        new ModuleColumnOption('suspended', $t('options.operational.status.suspended')),
                    ]),
                    ModuleColumnDefinition::textarea('notes', $t('columns.operational.notes'), defaultHidden: true),
                ],
            ),
            new ModuleDefinition(
                key: ModuleKey::Rqs,
                label: $t('modules.rqs.label'),
                singularLabel: $t('modules.rqs.singular_label'),
                description: $t('modules.rqs.description'),
                icon: 'award',
                apiEndpoint: 'rqs',
                filesFolder: 'RQS',
                sortableColumns: ['welder_name', 'sinete', 'code', 'process', 'standard', 'position', 'issue_date', 'expiration_date', 'status', 'created_at', 'updated_at'],
                filterableColumns: ['status', 'process', 'standard', 'position'],
                columns: [
                    ModuleColumnDefinition::text('welder_name', $t('columns.rqs.welder_name'), required: true),
                    ModuleColumnDefinition::text('sinete', $t('columns.rqs.sinete'), required: true),
                    ModuleColumnDefinition::text('code', $t('columns.rqs.code'), required: true),
                    ModuleColumnDefinition::select('process', $t('columns.rqs.process'), $processOptions, required: true),
                    ModuleColumnDefinition::select('standard', $t('columns.rqs.standard'), $standardOptions, required: true),
                    ModuleColumnDefinition::select('position', $t('columns.rqs.position'), $positionOptions),
                    ModuleColumnDefinition::text('thickness_range', $t('columns.rqs.thickness_range')),
                    ModuleColumnDefinition::text('diameter_range', $t('columns.rqs.diameter_range')),
                    ModuleColumnDefinition::date('issue_date', $t('columns.rqs.issue_date'), required: true),
                    ModuleColumnDefinition::date('expiration_date', $t('columns.rqs.expiration_date'), required: true),
                    ModuleColumnDefinition::select('status', $t('columns.rqs.status'), [
                        new ModuleColumnOption('active', $t('options.rqs.status.active')),
                        new ModuleColumnOption('expired', $t('options.rqs.status.expired')),
                        new ModuleColumnOption('suspended', $t('options.rqs.status.suspended')),
                    ]),
                    ModuleColumnDefinition::textarea('notes', $t('columns.rqs.notes'), defaultHidden: true),
                ],
            ),
            new ModuleDefinition(
                key: ModuleKey::Inspectors,
                label: $t('modules.inspectors.label'),
                singularLabel: $t('modules.inspectors.singular_label'),
                description: $t('modules.inspectors.description'),
                icon: 'search-check',
                apiEndpoint: 'inspectors',
                filesFolder: 'Inspetores',
                sortableColumns: ['name', 'certification_level', 'modality', 'registration_code', 'expiration_date', 'status', 'created_at', 'updated_at'],
                filterableColumns: ['status', 'certification_level', 'modality'],
                columns: [
                    ModuleColumnDefinition::text('name', $t('columns.inspectors.name'), required: true),
                    ModuleColumnDefinition::select('certification_level', $t('columns.inspectors.certification_level'), [
                        new ModuleColumnOption('level_1', $t('options.inspectors.certification_level.level_1')),
                        new ModuleColumnOption('level_2', $t('options.inspectors.certification_level.level_2')),
                        new ModuleColumnOption('level_3', $t('options.inspectors.certification_level.level_3')),
                    ], required: true),
                    ModuleColumnDefinition::select('modality', $t('columns.inspectors.modality'), $inspectionTypeOptions),
                    ModuleColumnDefinition::text('registration_code', $t('columns.inspectors.registration_code')),
                    ModuleColumnDefinition::date('expiration_date', $t('columns.inspectors.expiration_date'), required: true),
                    ModuleColumnDefinition::select('status', $t('columns.inspectors.status'), $recordStatusOptions),
                    ModuleColumnDefinition::textarea('notes', $t('columns.inspectors.notes'), defaultHidden: true),
                ],
            ),
            new ModuleDefinition(
                key: ModuleKey::Equipments,
                label: $t('modules.equipments.label'),
                singularLabel: $t('modules.equipments.singular_label'),
                description: $t('modules.equipments.description'),
                icon: 'wrench',
                apiEndpoint: 'equipments',
                filesFolder: 'Equipamentos',
                sortableColumns: ['name', 'type', 'serial_number', 'manufacturer', 'model', 'last_calibration_date', 'calibration_expiration_date', 'status', 'created_at', 'updated_at'],
                filterableColumns: ['status', 'type'],
                columns: [
                    ModuleColumnDefinition::text('name', $t('columns.equipments.name'), required: true),
                    ModuleColumnDefinition::select('type', $t('columns.equipments.type'), [
                        new ModuleColumnOption('welding_machine', $t('options.equipments.type.welding_machine')),
                        new ModuleColumnOption('oven', $t('options.equipments.type.oven')),
                        new ModuleColumnOption('instrument', $t('options.equipments.type.instrument')),
                        new ModuleColumnOption('other', $t('options.equipments.type.other')),
                    ], required: true),
                    ModuleColumnDefinition::text('serial_number', $t('columns.equipments.serial_number'), required: true),
                    ModuleColumnDefinition::text('manufacturer', $t('columns.equipments.manufacturer')),
                    ModuleColumnDefinition::text('model', $t('columns.equipments.model')),
                    ModuleColumnDefinition::date('last_calibration_date', $t('columns.equipments.last_calibration_date')),
                    ModuleColumnDefinition::date('calibration_expiration_date', $t('columns.equipments.calibration_expiration_date')),
                    ModuleColumnDefinition::select('status', $t('columns.equipments.status'), [
                        new ModuleColumnOption('active', $t('options.equipments.status.active')),
                        new ModuleColumnOption('maintenance', $t('options.equipments.status.maintenance')),
                        new ModuleColumnOption('inactive', $t('options.equipments.status.inactive')),
                    ]),
                    ModuleColumnDefinition::textarea('notes', $t('columns.equipments.notes'), defaultHidden: true),
                ],
            ),
            new ModuleDefinition(
                key: ModuleKey::Consumables,
                label: $t('modules.consumables.label'),
                singularLabel: $t('modules.consumables.singular_label'),
                description: $t('modules.consumables.description'),
                icon: 'package',
                apiEndpoint: 'consumables',
                filesFolder: 'Consumíveis',
                sortableColumns: ['name', 'type', 'aws_classification', 'batch_number', 'certificate_number', 'expiration_date', 'status', 'created_at', 'updated_at'],
                filterableColumns: ['status', 'type'],
                columns: [
                    ModuleColumnDefinition::text('name', $t('columns.consumables.name'), required: true),
                    ModuleColumnDefinition::select('type', $t('columns.consumables.type'), [
                        new ModuleColumnOption('electrode', $t('options.consumables.type.electrode')),
                        new ModuleColumnOption('wire', $t('options.consumables.type.wire')),
                        new ModuleColumnOption('gas', $t('options.consumables.type.gas')),
                        new ModuleColumnOption('other', $t('options.consumables.type.other')),
                    ], required: true),
                    ModuleColumnDefinition::text('aws_classification', $t('columns.consumables.aws_classification')),
                    ModuleColumnDefinition::text('batch_number', $t('columns.consumables.batch_number')),
                    ModuleColumnDefinition::text('certificate_number', $t('columns.consumables.certificate_number')),
                    ModuleColumnDefinition::date('expiration_date', $t('columns.consumables.expiration_date')),
                    ModuleColumnDefinition::select('status', $t('columns.consumables.status'), [
                        new ModuleColumnOption('available', $t('options.consumables.status.available')),
                        new ModuleColumnOption('consumed', $t('options.consumables.status.consumed')),
                        new ModuleColumnOption('expired', $t('options.consumables.status.expired')),
                    ]),
                    ModuleColumnDefinition::textarea('notes', $t('columns.consumables.notes'), defaultHidden: true),
                ],
            ),
            new ModuleDefinition(
                key: ModuleKey::Rqps,
                label: $t('modules.rqps.label'),
                singularLabel: $t('modules.rqps.singular_label'),
                description: $t('modules.rqps.description'),
                icon: 'file-text',
                apiEndpoint: 'rqps',
                filesFolder: 'RQPS',
                sortableColumns: ['code', 'title', 'process', 'standard', 'revision', 'issue_date', 'expiration_date', 'status', 'created_at', 'updated_at'],
                filterableColumns: ['status', 'process', 'standard'],
                columns: [
                    ModuleColumnDefinition::text('code', $t('columns.rqps.code'), required: true),
                    ModuleColumnDefinition::text('title', $t('columns.rqps.title'), required: true),
                    ModuleColumnDefinition::select('process', $t('columns.rqps.process'), $processOptions, required: true),
                    ModuleColumnDefinition::select('standard', $t('columns.rqps.standard'), $standardOptions),
                    ModuleColumnDefinition::text('thickness_range', $t('columns.rqps.thickness_range')),
                    ModuleColumnDefinition::text('revision', $t('columns.rqps.revision')),
                    ModuleColumnDefinition::date('issue_date', $t('columns.rqps.issue_date'), required: true),
                    ModuleColumnDefinition::date('expiration_date', $t('columns.rqps.expiration_date')),
                    ModuleColumnDefinition::select('status', $t('columns.rqps.status'), $documentStatusOptions),
                    ModuleColumnDefinition::textarea('notes', $t('columns.rqps.notes'), defaultHidden: true),
                ],
            ),
            new ModuleDefinition(
                key: ModuleKey::Eps,
                label: $t('modules.eps.label'),
                singularLabel: $t('modules.eps.singular_label'),
                description: $t('modules.eps.description'),
                icon: 'file-cog',
                apiEndpoint: 'eps',
                filesFolder: 'EPS',
                sortableColumns: ['rqps_id', 'code', 'revision', 'process', 'status', 'created_at', 'updated_at'],
                filterableColumns: ['rqps_id', 'status', 'process'],
                columns: [
                    ModuleColumnDefinition::reference('rqps_id', $t('columns.eps.rqps_id'), ModuleKey::Rqps, required: true),
                    ModuleColumnDefinition::text('code', $t('columns.eps.code'), required: true),
                    ModuleColumnDefinition::text('revision', $t('columns.eps.revision'), required: true),
                    ModuleColumnDefinition::select('process', $t('columns.eps.process'), $processOptions, required: true),
                    ModuleColumnDefinition::textarea('description', $t('columns.eps.description')),
                    ModuleColumnDefinition::textarea('essential_parameters', $t('columns.eps.essential_parameters')),
                    ModuleColumnDefinition::select('status', $t('columns.eps.status'), $documentStatusOptions),
                    ModuleColumnDefinition::textarea('notes', $t('columns.eps.notes'), defaultHidden: true),
                ],
            ),
            new ModuleDefinition(
                key: ModuleKey::Ieis,
                label: $t('modules.ieis.label'),
                singularLabel: $t('modules.ieis.singular_label'),
                description: $t('modules.ieis.description'),
                icon: 'file-check',
                apiEndpoint: 'ieis',
                filesFolder: 'IEIS',
                sortableColumns: ['eps_id', 'project_id', 'code', 'revision', 'status', 'created_at', 'updated_at'],
                filterableColumns: ['eps_id', 'project_id', 'status'],
                columns: [
                    ModuleColumnDefinition::reference('eps_id', $t('columns.ieis.eps_id'), ModuleKey::Eps, required: true),
                    ModuleColumnDefinition::reference('project_id', $t('columns.ieis.project_id'), ModuleKey::Projects, required: true),
                    ModuleColumnDefinition::text('code', $t('columns.ieis.code'), required: true),
                    ModuleColumnDefinition::text('revision', $t('columns.ieis.revision'), required: true),
                    ModuleColumnDefinition::textarea('description', $t('columns.ieis.description')),
                    ModuleColumnDefinition::select('status', $t('columns.ieis.status'), $documentStatusOptions),
                    ModuleColumnDefinition::textarea('notes', $t('columns.ieis.notes'), defaultHidden: true),
                ],
            ),
            new ModuleDefinition(
                key: ModuleKey::Joints,
                label: $t('modules.joints.label'),
                singularLabel: $t('modules.joints.singular_label'),
                description: $t('modules.joints.description'),
                icon: 'git-branch',
                apiEndpoint: 'joints',
                filesFolder: 'Juntas',
                sortableColumns: ['project_id', 'rqs_id', 'eps_id', 'code', 'joint_type', 'position', 'weld_date', 'inspection_date', 'status', 'created_at', 'updated_at'],
                filterableColumns: ['project_id', 'rqs_id', 'eps_id', 'status'],
                columns: [
                    ModuleColumnDefinition::reference('project_id', $t('columns.joints.project_id'), ModuleKey::Projects, required: true),
                    ModuleColumnDefinition::text('code', $t('columns.joints.code'), required: true),
                    ModuleColumnDefinition::reference('rqs_id', $t('columns.joints.rqs_id'), ModuleKey::Rqs, required: true),
                    ModuleColumnDefinition::reference('eps_id', $t('columns.joints.eps_id'), ModuleKey::Eps, required: true),
                    ModuleColumnDefinition::select('joint_type', $t('columns.joints.joint_type'), [
                        new ModuleColumnOption('butt', $t('options.joints.joint_type.butt')),
                        new ModuleColumnOption('fillet', $t('options.joints.joint_type.fillet')),
                        new ModuleColumnOption('tee', $t('options.joints.joint_type.tee')),
                        new ModuleColumnOption('corner', $t('options.joints.joint_type.corner')),
                        new ModuleColumnOption('lap', $t('options.joints.joint_type.lap')),
                    ]),
                    ModuleColumnDefinition::select('position', $t('columns.joints.position'), $positionOptions),
                    ModuleColumnDefinition::reference('consumable_id', $t('columns.joints.consumable_id'), ModuleKey::Consumables),
                    ModuleColumnDefinition::reference('equipment_id', $t('columns.joints.equipment_id'), ModuleKey::Equipments),
                    ModuleColumnDefinition::date('weld_date', $t('columns.joints.weld_date')),
                    ModuleColumnDefinition::date('inspection_date', $t('columns.joints.inspection_date')),
                    ModuleColumnDefinition::select('status', $t('columns.joints.status'), [
                        new ModuleColumnOption('pending', $t('options.joints.status.pending')),
                        new ModuleColumnOption('welded', $t('options.joints.status.welded')),
                        new ModuleColumnOption('approved', $t('options.joints.status.approved')),
                        new ModuleColumnOption('rejected', $t('options.joints.status.rejected')),
                    ]),
                    ModuleColumnDefinition::textarea('notes', $t('columns.joints.notes'), defaultHidden: true),
                ],
            ),
            new ModuleDefinition(
                key: ModuleKey::Inspections,
                label: $t('modules.inspections.label'),
                singularLabel: $t('modules.inspections.singular_label'),
                description: $t('modules.inspections.description'),
                icon: 'clipboard-check',
                apiEndpoint: 'inspections',
                filesFolder: 'Inspeções',
                sortableColumns: ['joint_id', 'inspector_id', 'type', 'code', 'inspection_date', 'result', 'created_at', 'updated_at'],
                filterableColumns: ['joint_id', 'inspector_id', 'type', 'result'],
                columns: [
                    ModuleColumnDefinition::reference('joint_id', $t('columns.inspections.joint_id'), ModuleKey::Joints, required: true),
                    ModuleColumnDefinition::reference('inspector_id', $t('columns.inspections.inspector_id'), ModuleKey::Inspectors, required: true),
                    ModuleColumnDefinition::select('type', $t('columns.inspections.type'), $inspectionTypeOptions, required: true),
                    ModuleColumnDefinition::text('code', $t('columns.inspections.code'), required: true),
                    ModuleColumnDefinition::date('inspection_date', $t('columns.inspections.inspection_date'), required: true),
                    ModuleColumnDefinition::select('result', $t('columns.inspections.result'), [
                        new ModuleColumnOption('approved', $t('options.inspections.result.approved')),
                        new ModuleColumnOption('rejected', $t('options.inspections.result.rejected')),
                        new ModuleColumnOption('pending', $t('options.inspections.result.pending')),
                    ], required: true),
                    ModuleColumnDefinition::textarea('notes', $t('columns.inspections.notes'), defaultHidden: true),
                ],
            ),
        ];
    }
}
