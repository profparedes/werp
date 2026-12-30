<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\ProjectStatus;
use App\Enums\UserRole;
use App\Models\Project;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Tests\TestCase;

class LocalizationTest extends TestCase
{
    use RefreshDatabase;

    private function tokenFor(UserRole $role = UserRole::Admin): string
    {
        $user = User::factory()->create(['role' => $role]);

        return $user->createToken('localization-test')->plainTextToken;
    }

    public function test_missing_accept_language_defaults_to_pt_br(): void
    {
        $this->getJson('/api/catalog')
            ->assertUnauthorized()
            ->assertJsonPath('error.message', 'Não autenticado.');

        $token = $this->tokenFor();

        $this->withToken($token)
            ->getJson('/api/catalog')
            ->assertOk()
            ->assertJsonPath('data.0.label', 'Empresas')
            ->assertJsonPath('data.0.singular_label', 'Empresa')
            ->assertJsonPath('data.0.columns.0.label', 'Tipo')
            ->assertJsonPath('data.0.columns.0.options.0.label', 'Cliente');

        $this->flushHeaders()
            ->getJson('/api/nao-existe')
            ->assertNotFound()
            ->assertJsonPath('error.code', 'NOT_FOUND')
            ->assertJsonPath('error.message', 'Recurso não encontrado.');
    }

    public function test_accept_language_pt_br_returns_portuguese_catalog_and_errors(): void
    {
        $this->withHeader('Accept-Language', 'pt-BR')
            ->getJson('/api/catalog')
            ->assertUnauthorized()
            ->assertJsonPath('error.code', 'UNAUTHENTICATED')
            ->assertJsonPath('error.message', 'Não autenticado.');

        $this->withHeader('Accept-Language', 'pt-BR')
            ->postJson('/api/auth/login', [
                'email' => 'not-an-email',
            ])
            ->assertUnprocessable()
            ->assertJsonPath('error.code', 'VALIDATION_ERROR')
            ->assertJsonPath('error.message', 'Os dados informados são inválidos.')
            ->assertJsonPath('error.details.email.0', 'O campo e-mail deve ser um endereço de e-mail válido.');

        $this->withHeader('Accept-Language', 'pt-BR')
            ->getJson('/api/nao-existe')
            ->assertNotFound()
            ->assertJsonPath('error.message', 'Recurso não encontrado.');

        $token = $this->tokenFor();

        $this->withToken($token)
            ->withHeader('Accept-Language', 'pt-BR')
            ->getJson('/api/catalog')
            ->assertOk()
            ->assertJsonPath('data.0.label', 'Empresas')
            ->assertJsonPath('data.2.label', 'Operacional')
            ->assertJsonPath('data.11.label', 'Inspeções / END');
    }

    public function test_accept_language_en_translates_catalog_validation_auth_and_not_found(): void
    {
        $token = $this->tokenFor();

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
            ->assertJsonPath('data.0.columns.0.label', 'Type')
            ->assertJsonPath('data.0.columns.0.options.0.value', 'customer')
            ->assertJsonPath('data.0.columns.0.options.0.label', 'Customer')
            ->assertJsonPath('data.2.label', 'Operational')
            ->assertJsonPath('data.3.label', 'RQS')
            ->assertJsonPath('data.4.label', 'Inspectors')
            ->assertJsonPath('data.5.label', 'Equipment')
            ->assertJsonPath('data.6.label', 'Consumables')
            ->assertJsonPath('data.10.label', 'Joints / Weld Map')
            ->assertJsonPath('data.11.label', 'Inspections / NDT');

        $rqs = collect($response->json('data'))->firstWhere('key', 'rqs');
        $this->assertIsArray($rqs);
        $rqsColumns = collect($rqs['columns'])->keyBy('key');
        $this->assertSame('Welder name', $rqsColumns['welder_name']['label']);
        $this->assertSame('Stamp', $rqsColumns['sinete']['label']);
        $this->assertSame(['value' => 'active', 'label' => 'Active'], $rqsColumns['status']['options'][0]);

        Auth::forgetGuards();

        $this->flushHeaders()
            ->withHeader('Accept-Language', 'en')
            ->getJson('/api/catalog')
            ->assertUnauthorized()
            ->assertJsonPath('error.code', 'UNAUTHENTICATED')
            ->assertJsonPath('error.message', 'Unauthenticated.');

        $this->withHeader('Accept-Language', 'en')
            ->postJson('/api/auth/login', [
                'email' => 'not-an-email',
            ])
            ->assertUnprocessable()
            ->assertJsonPath('error.code', 'VALIDATION_ERROR')
            ->assertJsonPath('error.message', 'The provided data is invalid.')
            ->assertJsonPath('error.details.email.0', 'The email field must be a valid email address.');

        $this->withHeader('Accept-Language', 'en')
            ->getJson('/api/nao-existe')
            ->assertNotFound()
            ->assertJsonPath('error.code', 'NOT_FOUND')
            ->assertJsonPath('error.message', 'Resource not found.');
    }

    public function test_accept_language_en_us_maps_to_en(): void
    {
        $token = $this->tokenFor();

        $this->withToken($token)
            ->withHeader('Accept-Language', 'en-US')
            ->getJson('/api/catalog')
            ->assertOk()
            ->assertJsonPath('data.0.label', 'Companies')
            ->assertJsonPath('data.2.singular_label', 'Operational');
    }

    public function test_quality_list_prefers_supported_language_by_weight(): void
    {
        $token = $this->tokenFor();

        $this->withToken($token)
            ->withHeader('Accept-Language', 'pt-BR,en;q=0.9')
            ->getJson('/api/catalog')
            ->assertOk()
            ->assertJsonPath('data.0.label', 'Empresas');

        $this->withToken($token)
            ->withHeader('Accept-Language', 'en;q=0.5,pt-BR;q=0.9')
            ->getJson('/api/catalog')
            ->assertOk()
            ->assertJsonPath('data.0.label', 'Empresas');

        $this->withToken($token)
            ->withHeader('Accept-Language', 'fr-FR,en;q=0.8')
            ->getJson('/api/catalog')
            ->assertOk()
            ->assertJsonPath('data.0.label', 'Companies');

        $this->withToken($token)
            ->withHeader('Accept-Language', 'en;q=0,fr;q=0.9')
            ->getJson('/api/catalog')
            ->assertOk()
            ->assertJsonPath('data.0.label', 'Empresas');
    }

    public function test_unknown_language_falls_back_to_pt_br(): void
    {
        $token = $this->tokenFor();

        $this->withToken($token)
            ->withHeader('Accept-Language', 'fr')
            ->getJson('/api/catalog')
            ->assertOk()
            ->assertJsonPath('data.0.label', 'Empresas');
    }

    public function test_locale_does_not_leak_between_requests(): void
    {
        $token = $this->tokenFor();

        $this->withToken($token)
            ->withHeader('Accept-Language', 'en')
            ->getJson('/api/catalog')
            ->assertOk()
            ->assertJsonPath('data.0.label', 'Companies');

        $this->assertSame('pt_BR', app()->getLocale());

        $this->flushHeaders()
            ->withToken($token)
            ->getJson('/api/catalog')
            ->assertOk()
            ->assertJsonPath('data.0.label', 'Empresas');

        $this->withHeader('Accept-Language', 'pt-BR')
            ->getJson('/api/catalog')
            ->assertOk()
            ->assertJsonPath('data.0.label', 'Empresas');

        $this->withHeader('Accept-Language', 'en-US')
            ->getJson('/api/catalog')
            ->assertOk()
            ->assertJsonPath('data.0.label', 'Companies');

        $this->assertSame('pt_BR', app()->getLocale());
    }

    public function test_catalog_contract_keys_and_values_are_preserved_across_locales(): void
    {
        $token = $this->tokenFor();

        $pt = $this->withToken($token)
            ->withHeader('Accept-Language', 'pt-BR')
            ->getJson('/api/catalog')
            ->assertOk()
            ->json('data');

        $en = $this->withToken($token)
            ->withHeader('Accept-Language', 'en')
            ->getJson('/api/catalog')
            ->assertOk()
            ->json('data');

        $this->assertCount(12, $pt);
        $this->assertCount(12, $en);

        foreach ($pt as $index => $ptModule) {
            $enModule = $en[$index];

            foreach (['key', 'icon', 'api_endpoint', 'files_folder', 'sortable_columns', 'filterable_columns'] as $field) {
                $this->assertSame($ptModule[$field], $enModule[$field], $ptModule['key'].'.'.$field);
            }

            $this->assertCount(count($ptModule['columns']), $enModule['columns']);
            $this->assertIsString($enModule['label']);
            $this->assertNotSame('', $enModule['label']);
            $this->assertNotSame($ptModule['description'], $enModule['description']);

            foreach ($ptModule['columns'] as $columnIndex => $ptColumn) {
                $enColumn = $enModule['columns'][$columnIndex];

                foreach (['key', 'type', 'required', 'hideable', 'reference_module', 'default_hidden'] as $field) {
                    $this->assertSame(
                        $ptColumn[$field],
                        $enColumn[$field],
                        $ptModule['key'].'.'.$ptColumn['key'].'.'.$field,
                    );
                }

                $this->assertIsString($enColumn['label']);
                $this->assertNotSame('', $enColumn['label']);
                $this->assertSame(
                    array_column($ptColumn['options'], 'value'),
                    array_column($enColumn['options'], 'value'),
                    $ptModule['key'].'.'.$ptColumn['key'].'.options.value',
                );
                $this->assertCount(count($ptColumn['options']), $enColumn['options']);

                foreach ($ptColumn['options'] as $optionIndex => $ptOption) {
                    $this->assertSame(
                        array_keys($ptOption),
                        array_keys($enColumn['options'][$optionIndex]),
                        $ptModule['key'].'.'.$ptColumn['key'].'.'.$ptOption['value'].'.shape',
                    );
                    $this->assertIsString($enColumn['options'][$optionIndex]['label']);
                    $this->assertNotSame('', $enColumn['options'][$optionIndex]['label']);
                }
            }
        }
    }

    public function test_settings_catalog_and_validation_messages_use_request_locale(): void
    {
        $token = $this->tokenFor(UserRole::Admin);

        $this->withToken($token)
            ->withHeader('Accept-Language', 'en')
            ->getJson('/api/settings/modules')
            ->assertOk()
            ->assertJsonPath('data.0.key', 'companies')
            ->assertJsonPath('data.0.label', 'Companies')
            ->assertJsonPath('data.0.columns.0.label', 'Type')
            ->assertJsonPath('data.0.columns.0.options.0.value', 'customer')
            ->assertJsonPath('data.0.columns.0.options.0.label', 'Customer');

        $this->withToken($token)
            ->withHeader('Accept-Language', 'en')
            ->putJson('/api/settings/modules/companies', [])
            ->assertUnprocessable()
            ->assertJsonPath('error.message', 'The provided data is invalid.')
            ->assertJsonPath(
                'error.details.is_enabled.0',
                'Provide at least one of the fields is_enabled or hidden_columns.',
            );

        $unknownColumn = $this->withToken($token)
            ->withHeader('Accept-Language', 'en')
            ->putJson('/api/settings/modules/companies', [
                'hidden_columns' => ['unknown_column'],
            ]);

        $unknownColumn->assertUnprocessable();
        $this->assertSame(
            'The selected column does not exist in the module or cannot be hidden.',
            $unknownColumn->json('error.details')['hidden_columns.0'][0] ?? null,
        );

        $this->withToken($token)
            ->withHeader('Accept-Language', 'pt-BR')
            ->putJson('/api/settings/modules/companies', [])
            ->assertUnprocessable()
            ->assertJsonPath(
                'error.details.is_enabled.0',
                'Informe ao menos um dos campos is_enabled ou hidden_columns.',
            );
    }

    public function test_business_and_auth_messages_are_translated_to_english(): void
    {
        $user = User::factory()->create([
            'email' => 'english@example.com',
            'password' => 'secret-password',
        ]);

        $this->withHeader('Accept-Language', 'en')
            ->postJson('/api/auth/login', [
                'email' => 'english@example.com',
                'password' => 'wrong-password',
            ])
            ->assertUnauthorized()
            ->assertJsonPath('error.code', 'UNAUTHENTICATED')
            ->assertJsonPath('error.message', 'These credentials do not match our records.');

        $inactive = User::factory()->create([
            'email' => 'inactive-en@example.com',
            'password' => 'secret-password',
            'is_active' => false,
        ]);

        $this->withHeader('Accept-Language', 'en')
            ->postJson('/api/auth/login', [
                'email' => 'inactive-en@example.com',
                'password' => 'secret-password',
            ])
            ->assertForbidden()
            ->assertJsonPath('error.code', 'FORBIDDEN')
            ->assertJsonPath('error.message', 'User is inactive.');

        $token = $user->createToken('en')->plainTextToken;

        $this->withToken($token)
            ->withHeader('Accept-Language', 'en')
            ->deleteJson('/api/files/00000000-0000-0000-0000-000000000000')
            ->assertNotFound()
            ->assertJsonPath('error.code', 'NOT_FOUND')
            ->assertJsonPath('error.message', 'Resource not found.');
    }

    public function test_timeline_labels_derived_from_catalog_follow_request_locale(): void
    {
        $token = $this->tokenFor();
        $user = User::whereHas('tokens', static fn ($query) => $query->where('name', 'localization-test'))->firstOrFail();

        Project::factory()->for($user->tenant)->create([
            'company_id' => null,
            'code' => 'OS-LOCALE-001',
            'name' => 'Projeto Localização',
            'status' => ProjectStatus::InProgress,
            'start_date' => now()->subDays(5)->toDateString(),
            'end_date' => now()->addDays(5)->toDateString(),
        ]);

        $this->withToken($token)
            ->withHeader('Accept-Language', 'en')
            ->getJson('/api/timeline')
            ->assertOk()
            ->assertJsonPath('data.items.0.module_key', 'projects')
            ->assertJsonPath('data.items.0.module_label', 'Projects / Work Orders')
            ->assertJsonPath('data.items.0.date_label', 'Expected end date');

        $this->withToken($token)
            ->withHeader('Accept-Language', 'pt-BR')
            ->getJson('/api/timeline')
            ->assertOk()
            ->assertJsonPath('data.items.0.module_key', 'projects')
            ->assertJsonPath('data.items.0.module_label', 'Projetos / OS')
            ->assertJsonPath('data.items.0.date_label', 'Previsão de término');
    }
}
