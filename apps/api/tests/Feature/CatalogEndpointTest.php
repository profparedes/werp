<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CatalogEndpointTest extends TestCase
{
    use RefreshDatabase;

    public function test_catalog_endpoint_requires_authentication(): void
    {
        $this->getJson('/api/catalog')
            ->assertUnauthorized()
            ->assertJson([
                'error' => [
                    'code' => 'UNAUTHENTICATED',
                    'message' => 'Não autenticado.',
                ],
            ]);
    }

    public function test_catalog_endpoint_returns_json_401_even_without_accept_header(): void
    {
        $this->get('/api/catalog')
            ->assertUnauthorized()
            ->assertJsonPath('error.code', 'UNAUTHENTICATED');
    }

    public function test_authenticated_user_receives_the_full_catalog(): void
    {
        $user = User::factory()->create();
        $token = $user->createToken('catalog-test')->plainTextToken;

        $response = $this->withToken($token)->getJson('/api/catalog');

        $response->assertOk()
            ->assertJsonCount(12, 'data')
            ->assertJsonPath('data.0.key', 'companies')
            ->assertJsonPath('data.2.key', 'operational')
            ->assertJsonPath('data.11.key', 'inspections')
            ->assertJsonStructure([
                'data' => [
                    '*' => [
                        'key',
                        'label',
                        'singular_label',
                        'description',
                        'icon',
                        'api_endpoint',
                        'files_folder',
                        'sortable_columns',
                        'filterable_columns',
                        'columns' => [
                            '*' => [
                                'key',
                                'label',
                                'type',
                                'required',
                                'hideable',
                                'options',
                                'reference_module',
                                'default_hidden',
                            ],
                        ],
                    ],
                ],
            ]);

        $operational = collect($response->json('data'))->firstWhere('key', 'operational');

        $this->assertIsArray($operational);
        $this->assertSame('Operacional', $operational['label']);
        $this->assertSame('Operacional', $operational['singular_label']);
        $this->assertSame('hard-hat', $operational['icon']);
        $this->assertSame('operational', $operational['api_endpoint']);
        $this->assertSame('Operacional', $operational['files_folder']);
        $this->assertSame(
            ['name', 'function', 'registration_code', 'status', 'notes'],
            array_column($operational['columns'], 'key'),
        );
        $name = collect($operational['columns'])->firstWhere('key', 'name');
        $function = collect($operational['columns'])->firstWhere('key', 'function');
        $registration = collect($operational['columns'])->firstWhere('key', 'registration_code');
        $status = collect($operational['columns'])->firstWhere('key', 'status');
        $notes = collect($operational['columns'])->firstWhere('key', 'notes');

        $this->assertTrue($name['required']);
        $this->assertFalse($name['hideable']);
        $this->assertTrue($function['required']);
        $this->assertFalse($function['hideable']);
        $this->assertFalse($registration['required']);
        $this->assertTrue($registration['hideable']);
        $this->assertFalse($status['required']);
        $this->assertTrue($status['hideable']);
        $this->assertSame(
            [
                ['value' => 'active', 'label' => 'Ativo'],
                ['value' => 'inactive', 'label' => 'Inativo'],
                ['value' => 'suspended', 'label' => 'Suspenso'],
            ],
            $status['options'],
        );
        $this->assertSame('textarea', $notes['type']);
        $this->assertTrue($notes['required'] === false);
        $this->assertTrue($notes['hideable']);
        $this->assertTrue($notes['default_hidden']);
        $this->assertSame(['status'], $operational['filterable_columns']);

        $rqs = collect($response->json('data'))->firstWhere('key', 'rqs');
        $this->assertIsArray($rqs);
        $this->assertSame(
            ['welder_name', 'sinete'],
            array_slice(array_column($rqs['columns'], 'key'), 0, 2),
        );
        $welderName = collect($rqs['columns'])->firstWhere('key', 'welder_name');
        $rqsSinete = collect($rqs['columns'])->firstWhere('key', 'sinete');
        $this->assertSame('Nome do soldador', $welderName['label']);
        $this->assertSame('text', $welderName['type']);
        $this->assertTrue($welderName['required']);
        $this->assertSame('Sinete', $rqsSinete['label']);
        $this->assertSame('text', $rqsSinete['type']);
        $this->assertTrue($rqsSinete['required']);
        $this->assertSame(
            ['status', 'process', 'standard', 'position'],
            $rqs['filterable_columns'],
        );
        $this->assertContains('welder_name', $rqs['sortable_columns']);
        $this->assertContains('sinete', $rqs['sortable_columns']);

        $joints = collect($response->json('data'))->firstWhere('key', 'joints');
        $this->assertIsArray($joints);
        $rqsId = collect($joints['columns'])->firstWhere('key', 'rqs_id');
        $this->assertSame('RQS / Soldador', $rqsId['label']);
        $this->assertSame('reference', $rqsId['type']);
        $this->assertSame('rqs', $rqsId['reference_module']);
        $this->assertTrue($rqsId['required']);
        $this->assertContains('rqs_id', $joints['sortable_columns']);
        $this->assertContains('rqs_id', $joints['filterable_columns']);
    }

    public function test_authenticated_user_receives_the_catalog_in_english(): void
    {
        $user = User::factory()->create();
        $token = $user->createToken('catalog-test-en')->plainTextToken;

        $response = $this->withToken($token)
            ->withHeader('Accept-Language', 'en')
            ->getJson('/api/catalog');

        $response->assertOk()
            ->assertJsonCount(12, 'data')
            ->assertJsonPath('data.0.key', 'companies')
            ->assertJsonPath('data.0.label', 'Companies')
            ->assertJsonPath('data.0.singular_label', 'Company')
            ->assertJsonPath('data.0.description', 'Customers, suppliers, and partners.')
            ->assertJsonPath('data.0.files_folder', 'Empresas')
            ->assertJsonPath('data.0.columns.0.key', 'type')
            ->assertJsonPath('data.0.columns.0.label', 'Type')
            ->assertJsonPath('data.0.columns.0.options.0.value', 'customer')
            ->assertJsonPath('data.0.columns.0.options.0.label', 'Customer')
            ->assertJsonPath('data.2.label', 'Operational')
            ->assertJsonPath('data.2.singular_label', 'Operational')
            ->assertJsonPath('data.2.files_folder', 'Operacional')
            ->assertJsonPath('data.11.label', 'Inspections / NDT');

        $operational = collect($response->json('data'))->firstWhere('key', 'operational');

        $this->assertIsArray($operational);
        $this->assertSame(
            ['name', 'function', 'registration_code', 'status', 'notes'],
            array_column($operational['columns'], 'key'),
        );
        $status = collect($operational['columns'])->firstWhere('key', 'status');
        $this->assertSame('Status', $status['label']);
        $this->assertSame(
            [
                ['value' => 'active', 'label' => 'Active'],
                ['value' => 'inactive', 'label' => 'Inactive'],
                ['value' => 'suspended', 'label' => 'Suspended'],
            ],
            $status['options'],
        );

        $rqs = collect($response->json('data'))->firstWhere('key', 'rqs');
        $welderName = collect($rqs['columns'])->firstWhere('key', 'welder_name');
        $rqsSinete = collect($rqs['columns'])->firstWhere('key', 'sinete');
        $this->assertSame('Welder name', $welderName['label']);
        $this->assertSame('Stamp', $rqsSinete['label']);

        $joints = collect($response->json('data'))->firstWhere('key', 'joints');
        $rqsId = collect($joints['columns'])->firstWhere('key', 'rqs_id');
        $this->assertSame('RQS / Welder', $rqsId['label']);
        $this->assertSame('reference', $rqsId['type']);
        $this->assertSame('rqs', $rqsId['reference_module']);

    }

    public function test_catalog_is_available_to_users_from_different_tenants(): void
    {
        $userA = User::factory()->create();
        $userB = User::factory()->create();

        $responseA = $this->withToken($userA->createToken('a')->plainTextToken)->getJson('/api/catalog');
        $responseB = $this->withToken($userB->createToken('b')->plainTextToken)->getJson('/api/catalog');

        $responseA->assertOk();
        $responseB->assertOk();
        $this->assertSame($responseA->json('data'), $responseB->json('data'));
    }
}
