<?php

declare(strict_types=1);

namespace Tests\Unit\Catalog;

use App\Support\Catalog\ModuleCatalog;
use App\Support\Catalog\ModuleColumnType;
use App\Support\Catalog\ModuleKey;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

class ModuleCatalogTest extends TestCase
{
    public function test_catalog_defines_the_twelve_official_modules_in_order(): void
    {
        $catalog = new ModuleCatalog;
        $modules = $catalog->all();

        $this->assertCount(12, $modules);
        $this->assertSame(
            ModuleKey::values(),
            array_map(static fn ($module): string => $module->key->value, $modules),
        );
        $this->assertSame(
            [
                'companies',
                'projects',
                'operational',
                'rqs',
                'inspectors',
                'equipments',
                'consumables',
                'rqps',
                'eps',
                'ieis',
                'joints',
                'inspections',
            ],
            ModuleKey::values(),
        );

        foreach (ModuleKey::cases() as $key) {
            $this->assertTrue($catalog->exists($key->value));
            $this->assertSame($key, $catalog->get($key->value)->key);
            $this->assertSame($key, $catalog->get($key)->key);
        }
    }

    public function test_every_module_has_label_description_icon_and_at_least_one_required_column(): void
    {
        $catalog = new ModuleCatalog;

        foreach ($catalog->all() as $module) {
            $this->assertNotSame('', $module->label, $module->key->value);
            $this->assertNotSame('', $module->singularLabel, $module->key->value);
            $this->assertNotSame('', $module->description, $module->key->value);
            $this->assertNotSame('', $module->icon, $module->key->value);
            $this->assertSame($module->key->value, $module->apiEndpoint, $module->key->value);
            $this->assertNotEmpty($module->columns, $module->key->value);

            $required = array_filter(
                $module->columns,
                static fn ($column): bool => $column->required,
            );

            $this->assertNotEmpty($required, sprintf('Módulo "%s" sem coluna obrigatória.', $module->key->value));
        }
    }

    public function test_every_module_exposes_sortable_and_filterable_metadata(): void
    {
        $catalog = new ModuleCatalog;

        foreach ($catalog->all() as $module) {
            $this->assertNotEmpty($module->sortableColumns, $module->key->value);
            $this->assertSame(
                array_values(array_unique($module->sortableColumns)),
                array_values($module->sortableColumns),
                $module->key->value,
            );

            $columnKeys = $module->columnKeys();

            foreach ($module->filterableColumns as $filter) {
                $this->assertContains($filter, $columnKeys, $module->key->value);
            }
        }
    }

    public function test_singular_labels_match_the_expected_contextual_actions(): void
    {
        $catalog = new ModuleCatalog;

        $this->assertSame('Empresa', $catalog->get('companies')->singularLabel);
        $this->assertSame('Projeto', $catalog->get('projects')->singularLabel);
        $this->assertSame('Operacional', $catalog->get('operational')->singularLabel);
        $this->assertSame('RQS', $catalog->get('rqs')->singularLabel);
        $this->assertSame('Junta', $catalog->get('joints')->singularLabel);
        $this->assertSame('Inspeção', $catalog->get('inspections')->singularLabel);
    }

    public function test_required_columns_are_never_hideable_and_optional_columns_are_hideable(): void
    {
        $catalog = new ModuleCatalog;

        foreach ($catalog->all() as $module) {
            foreach ($module->columns as $column) {
                $context = $module->key->value.'.'.$column->key;

                if ($column->required) {
                    $this->assertFalse($column->hideable, $context);
                    $this->assertFalse($column->defaultHidden, $context);
                    $this->assertNotContains($column->key, $module->hideableColumnKeys(), $context);
                } else {
                    $this->assertTrue($column->hideable, $context);
                    $this->assertContains($column->key, $module->hideableColumnKeys(), $context);
                }
            }
        }
    }

    public function test_columns_use_only_the_supported_types(): void
    {
        $catalog = new ModuleCatalog;

        foreach ($catalog->all() as $module) {
            foreach ($module->columns as $column) {
                $this->assertContains($column->type, ModuleColumnType::cases());
            }
        }
    }

    public function test_select_columns_have_non_empty_options_and_other_types_do_not(): void
    {
        $catalog = new ModuleCatalog;

        foreach ($catalog->all() as $module) {
            foreach ($module->columns as $column) {
                $context = $module->key->value.'.'.$column->key;

                if ($column->type === ModuleColumnType::Select) {
                    $this->assertNotEmpty($column->options, $context);

                    foreach ($column->options as $option) {
                        $this->assertNotSame('', $option->value, $context);
                        $this->assertNotSame('', $option->label, $context);
                    }
                } else {
                    $this->assertSame([], $column->options, $context);
                }
            }
        }
    }

    public function test_reference_columns_point_to_existing_modules(): void
    {
        $catalog = new ModuleCatalog;

        foreach ($catalog->all() as $module) {
            foreach ($module->columns as $column) {
                $context = $module->key->value.'.'.$column->key;

                if ($column->type === ModuleColumnType::Reference) {
                    $this->assertNotNull($column->referenceModule, $context);
                    $this->assertTrue($catalog->exists($column->referenceModule->value), $context);
                } else {
                    $this->assertNull($column->referenceModule, $context);
                }
            }
        }
    }

    public function test_column_keys_helpers_are_consistent_with_definition(): void
    {
        $catalog = new ModuleCatalog;

        $this->assertSame(
            ['name', 'function', 'registration_code', 'status', 'notes'],
            $catalog->columnKeys('operational'),
        );
        $this->assertSame(
            ['registration_code', 'status', 'notes'],
            $catalog->hideableColumnKeys('operational'),
        );
        $this->assertSame(
            ['name', 'function'],
            array_values(array_diff($catalog->columnKeys('operational'), $catalog->hideableColumnKeys('operational'))),
        );
    }

    public function test_operational_and_rqs_have_expected_required_columns(): void
    {
        $catalog = new ModuleCatalog;

        $operational = $catalog->get('operational');
        $this->assertTrue($operational->column('name')?->required);
        $this->assertTrue($operational->column('function')?->required);
        $this->assertFalse($operational->column('registration_code')?->required);
        $this->assertFalse($operational->column('status')?->required);
        $this->assertTrue($operational->column('notes')?->defaultHidden);
        $this->assertSame(
            ['name', 'function', 'registration_code', 'status', 'created_at', 'updated_at'],
            $operational->sortableColumns,
        );
        $this->assertSame(['status'], $operational->filterableColumns);

        $rqs = $catalog->get('rqs');
        foreach (['welder_name', 'sinete', 'code', 'process', 'standard', 'issue_date', 'expiration_date'] as $key) {
            $this->assertTrue($rqs->column($key)?->required, sprintf('rqs.%s deve ser obrigatória.', $key));
        }
        $this->assertSame(
            ['welder_name', 'sinete', 'code', 'process', 'standard', 'position', 'thickness_range', 'diameter_range', 'issue_date', 'expiration_date', 'status', 'notes'],
            $rqs->columnKeys(),
        );
        $this->assertSame(['welder_name', 'sinete'], array_slice($rqs->sortableColumns, 0, 2));

        $joints = $catalog->get('joints');
        $this->assertTrue($joints->column('rqs_id')?->required);
        $this->assertSame(ModuleKey::Rqs, $joints->column('rqs_id')?->referenceModule);
        $this->assertSame(
            ['project_id', 'code', 'rqs_id', 'eps_id', 'joint_type', 'position', 'consumable_id', 'equipment_id', 'weld_date', 'inspection_date', 'status', 'notes'],
            $joints->columnKeys(),
        );
        $this->assertContains('rqs_id', $joints->sortableColumns);
        $this->assertContains('rqs_id', $joints->filterableColumns);
    }

    public function test_files_folder_matches_expected_root_folder_per_module(): void
    {
        $catalog = new ModuleCatalog;

        $this->assertSame([
            'companies' => 'Empresas',
            'projects' => 'Projetos',
            'operational' => 'Operacional',
            'rqs' => 'RQS',
            'inspectors' => 'Inspetores',
            'equipments' => 'Equipamentos',
            'consumables' => 'Consumíveis',
            'rqps' => 'RQPS',
            'eps' => 'EPS',
            'ieis' => 'IEIS',
            'joints' => 'Juntas',
            'inspections' => 'Inspeções',
        ], array_column(array_map(
            static fn ($module): array => [
                'key' => $module->key->value,
                'folder' => $module->filesFolder,
            ],
            $catalog->all(),
        ), 'folder', 'key'));

        foreach ($catalog->all() as $module) {
            $this->assertNotSame('', trim($module->filesFolder), $module->key->value);
            $this->assertSame($module->filesFolder, $module->toArray()['files_folder'], $module->key->value);
        }
    }

    public function test_serialized_contract_contains_all_expected_fields(): void
    {
        $catalog = new ModuleCatalog;
        $payload = $catalog->get('companies')->toArray();

        $this->assertSame(
            [
                'key',
                'label',
                'singular_label',
                'description',
                'icon',
                'api_endpoint',
                'files_folder',
                'sortable_columns',
                'filterable_columns',
                'columns',
            ],
            array_keys($payload),
        );

        $this->assertSame('Empresa', $payload['singular_label']);
        $this->assertSame('companies', $payload['api_endpoint']);
        $this->assertSame('Empresas', $payload['files_folder']);
        $this->assertContains('name', $payload['sortable_columns']);
        $this->assertSame(['type'], $payload['filterable_columns']);

        foreach ($payload['columns'] as $column) {
            $this->assertSame(
                [
                    'key',
                    'label',
                    'type',
                    'required',
                    'hideable',
                    'options',
                    'reference_module',
                    'default_hidden',
                ],
                array_keys($column),
            );
            $this->assertIsArray($column['options']);
        }

        $firstOption = $payload['columns'][0]['options'][0];
        $this->assertSame(['value', 'label'], array_keys($firstOption));
    }

    public function test_unknown_module_is_rejected(): void
    {
        $catalog = new ModuleCatalog;

        $this->assertFalse($catalog->exists('unknown'));
        $this->expectException(InvalidArgumentException::class);

        $catalog->get('unknown');
    }
}
