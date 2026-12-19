<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use App\Enums\UserRole;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use RefreshDatabase;

    public function test_active_user_can_login_and_receive_a_bearer_token(): void
    {
        $tenant = Tenant::factory()->create(['name' => 'Tenant Alfa']);
        $user = User::factory()->for($tenant)->create([
            'email' => 'admin@example.com',
            'password' => 'secret-password',
            'role' => UserRole::Admin,
            'is_active' => true,
        ]);

        $response = $this->postJson('/api/auth/login', [
            'email' => '  ADMIN@example.com ',
            'password' => 'secret-password',
            'device_name' => 'navegador-teste',
        ]);

        $response->assertOk()
            ->assertJsonPath('data.token_type', 'Bearer')
            ->assertJsonPath('data.user.id', $user->id)
            ->assertJsonPath('data.user.tenant_id', $tenant->id)
            ->assertJsonPath('data.user.email', 'admin@example.com')
            ->assertJsonPath('data.user.role', 'admin')
            ->assertJsonPath('data.user.is_active', true)
            ->assertJsonPath('data.tenant.id', $tenant->id)
            ->assertJsonPath('data.tenant.name', 'Tenant Alfa')
            ->assertJsonMissingPath('data.user.password')
            ->assertJsonMissingPath('data.user.remember_token');

        $token = $response->json('data.token');

        $this->assertIsString($token);
        $this->assertNotSame('', $token);

        $this->assertDatabaseHas('personal_access_tokens', [
            'tokenable_type' => (new User)->getMorphClass(),
            'tokenable_id' => $user->id,
            'name' => 'navegador-teste',
        ]);

        $this->withToken($token)
            ->getJson('/api/auth/me')
            ->assertOk()
            ->assertJsonPath('data.user.id', $user->id)
            ->assertJsonPath('data.tenant.id', $tenant->id);
    }

    public function test_login_with_invalid_password_is_rejected(): void
    {
        $user = User::factory()->create([
            'email' => 'user@example.com',
            'password' => 'secret-password',
        ]);

        $response = $this->postJson('/api/auth/login', [
            'email' => 'user@example.com',
            'password' => 'wrong-password',
        ]);

        $response->assertUnauthorized()
            ->assertJson([
                'error' => [
                    'code' => 'UNAUTHENTICATED',
                    'message' => 'As credenciais informadas não correspondem aos nossos registros.',
                ],
            ]);

        $this->assertDatabaseMissing('personal_access_tokens', [
            'tokenable_id' => $user->id,
        ]);
    }

    public function test_login_with_unknown_email_is_rejected(): void
    {
        $response = $this->postJson('/api/auth/login', [
            'email' => 'nao-existe@example.com',
            'password' => 'secret-password',
        ]);

        $response->assertUnauthorized()
            ->assertJsonPath('error.code', 'UNAUTHENTICATED');
    }

    public function test_inactive_user_cannot_login(): void
    {
        $user = User::factory()->create([
            'email' => 'inactive@example.com',
            'password' => 'secret-password',
            'is_active' => false,
        ]);

        $this->assertTrue(Hash::check('secret-password', $user->password));

        $response = $this->postJson('/api/auth/login', [
            'email' => 'inactive@example.com',
            'password' => 'secret-password',
        ]);

        $response->assertForbidden()
            ->assertJson([
                'error' => [
                    'code' => 'FORBIDDEN',
                    'message' => 'Usuário inativo.',
                ],
            ]);

        $this->assertDatabaseMissing('personal_access_tokens', [
            'tokenable_id' => $user->id,
        ]);
    }

    public function test_login_validation_errors_use_the_api_error_envelope(): void
    {
        $response = $this->postJson('/api/auth/login', [
            'email' => 'not-an-email',
        ]);

        $response->assertUnprocessable()
            ->assertJsonPath('error.code', 'VALIDATION_ERROR')
            ->assertJsonStructure([
                'error' => [
                    'code',
                    'message',
                    'details' => ['email', 'password'],
                ],
            ]);
    }

    public function test_login_is_rate_limited(): void
    {
        User::factory()->create([
            'email' => 'throttle@example.com',
            'password' => 'secret-password',
        ]);

        $payload = [
            'email' => 'throttle@example.com',
            'password' => 'wrong-password',
        ];

        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->postJson('/api/auth/login', $payload)->assertUnauthorized();
        }

        $this->postJson('/api/auth/login', $payload)
            ->assertStatus(429)
            ->assertJson([
                'error' => [
                    'code' => 'TOO_MANY_REQUESTS',
                    'message' => 'Muitas requisições. Tente novamente mais tarde.',
                ],
            ]);
    }

    public function test_me_returns_the_authenticated_user_and_tenant(): void
    {
        $tenant = Tenant::factory()->create(['name' => 'Tenant Beta']);
        $user = User::factory()->for($tenant)->create([
            'name' => 'Usuária Teste',
            'email' => 'me@example.com',
            'role' => UserRole::Inspector,
        ]);

        $token = $user->createToken('teste')->plainTextToken;

        $this->withToken($token)
            ->getJson('/api/auth/me')
            ->assertOk()
            ->assertJsonPath('data.user.id', $user->id)
            ->assertJsonPath('data.user.name', 'Usuária Teste')
            ->assertJsonPath('data.user.email', 'me@example.com')
            ->assertJsonPath('data.user.role', 'inspector')
            ->assertJsonPath('data.tenant.id', $tenant->id)
            ->assertJsonPath('data.tenant.name', 'Tenant Beta')
            ->assertJsonMissingPath('data.user.password');
    }

    public function test_me_requires_a_valid_token(): void
    {
        $this->getJson('/api/auth/me')
            ->assertUnauthorized()
            ->assertJson([
                'error' => [
                    'code' => 'UNAUTHENTICATED',
                    'message' => 'Não autenticado.',
                ],
            ]);

        $this->withToken('token-invalido')
            ->getJson('/api/auth/me')
            ->assertUnauthorized()
            ->assertJsonPath('error.code', 'UNAUTHENTICATED');
    }

    public function test_me_rejects_an_expired_token(): void
    {
        $user = User::factory()->create();
        $token = $user->createToken('expirado', ['*'], now()->subMinute())->plainTextToken;

        $this->withToken($token)
            ->getJson('/api/auth/me')
            ->assertUnauthorized()
            ->assertJsonPath('error.code', 'UNAUTHENTICATED');
    }

    public function test_me_rejects_an_inactive_user_with_a_valid_token(): void
    {
        $user = User::factory()->create(['is_active' => false]);
        $token = $user->createToken('teste')->plainTextToken;

        $this->withToken($token)
            ->getJson('/api/auth/me')
            ->assertForbidden()
            ->assertJson([
                'error' => [
                    'code' => 'FORBIDDEN',
                    'message' => 'Usuário inativo.',
                ],
            ]);
    }

    public function test_logout_revokes_only_the_current_token(): void
    {
        $user = User::factory()->create();
        $currentToken = $user->createToken('atual');
        $otherToken = $user->createToken('outro');

        $this->withToken($currentToken->plainTextToken)
            ->postJson('/api/auth/logout')
            ->assertOk()
            ->assertJson(['data' => null]);

        $this->assertDatabaseMissing('personal_access_tokens', [
            'id' => $currentToken->accessToken->id,
        ]);
        $this->assertDatabaseHas('personal_access_tokens', [
            'id' => $otherToken->accessToken->id,
        ]);

        $this->withToken($currentToken->plainTextToken)
            ->getJson('/api/auth/me')
            ->assertUnauthorized();

        $this->withToken($otherToken->plainTextToken)
            ->getJson('/api/auth/me')
            ->assertOk();
    }

    public function test_logout_requires_authentication(): void
    {
        $this->postJson('/api/auth/logout')
            ->assertUnauthorized()
            ->assertJsonPath('error.code', 'UNAUTHENTICATED');
    }
}
