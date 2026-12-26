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
            ->assertJsonPath('data.2.key', 'welders')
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

        $welders = collect($response->json('data'))->firstWhere('key', 'welders');

        $this->assertIsArray($welders);
        $this->assertSame('Soldador', $welders['singular_label']);
        $this->assertSame('welders', $welders['api_endpoint']);
        $this->assertSame('Soldadores', $welders['files_folder']);
        $sinete = collect($welders['columns'])->firstWhere('key', 'sinete');
        $notes = collect($welders['columns'])->firstWhere('key', 'notes');

        $this->assertSame('text', $sinete['type']);
        $this->assertTrue($sinete['required']);
        $this->assertFalse($sinete['hideable']);
        $this->assertTrue($notes['required'] === false);
        $this->assertTrue($notes['hideable']);
        $this->assertTrue($notes['default_hidden']);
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
