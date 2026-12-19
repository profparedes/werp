<?php

namespace Tests\Feature;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use RuntimeException;
use Tests\TestCase;

class ApiErrorHandlingTest extends TestCase
{
    public function test_unknown_api_route_returns_json_404_envelope(): void
    {
        $response = $this->getJson('/api/nao-existe');

        $response->assertNotFound()
            ->assertJson([
                'error' => [
                    'code' => 'NOT_FOUND',
                    'message' => 'Recurso não encontrado.',
                ],
            ]);
    }

    public function test_unknown_api_route_returns_json_even_without_accept_header(): void
    {
        $response = $this->get('/api/nao-existe');

        $response->assertNotFound()
            ->assertHeader('Content-Type', 'application/json');
    }

    public function test_unsupported_method_returns_json_405_envelope(): void
    {
        $response = $this->postJson('/api/health');

        $response->assertStatus(405)
            ->assertJson([
                'error' => [
                    'code' => 'METHOD_NOT_ALLOWED',
                    'message' => 'Método HTTP não permitido para esta rota.',
                ],
            ]);
    }

    public function test_validation_error_returns_json_422_envelope_with_details(): void
    {
        Route::post('/api/_test/validate', function (Request $request) {
            $request->validate(['name' => ['required', 'string']]);

            return response()->json(['data' => ['ok' => true]]);
        });

        $response = $this->postJson('/api/_test/validate', []);

        $response->assertUnprocessable()
            ->assertJson([
                'error' => [
                    'code' => 'VALIDATION_ERROR',
                    'message' => 'Os dados informados são inválidos.',
                ],
            ])
            ->assertJsonPath('error.details.name.0', 'O campo name é obrigatório.');
    }

    public function test_unhandled_exception_returns_json_500_without_stack_trace(): void
    {
        config(['app.debug' => false]);

        Route::get('/api/_test/boom', function () {
            throw new RuntimeException('Falha interna sensível');
        });

        $response = $this->getJson('/api/_test/boom');

        $response->assertStatus(500)
            ->assertJson([
                'error' => [
                    'code' => 'INTERNAL_ERROR',
                    'message' => 'Erro interno do servidor.',
                ],
            ])
            ->assertJsonMissingPath('error.details')
            ->assertDontSee('Falha interna sensível')
            ->assertDontSee('trace');
    }

    public function test_cors_allows_configured_frontend_origin(): void
    {
        config(['cors.allowed_origins' => ['http://localhost:5173']]);

        $response = $this->withHeaders(['Origin' => 'http://localhost:5173'])
            ->getJson('/api/health');

        $response->assertOk()
            ->assertHeader('Access-Control-Allow-Origin', 'http://localhost:5173');
    }

    public function test_cors_rejects_unknown_origin(): void
    {
        config(['cors.allowed_origins' => [
            'http://localhost:5173',
            'https://app.werp.example',
        ]]);

        $response = $this->withHeaders(['Origin' => 'http://evil.example'])
            ->getJson('/api/health');

        $response->assertOk()
            ->assertHeaderMissing('Access-Control-Allow-Origin');
    }
}
