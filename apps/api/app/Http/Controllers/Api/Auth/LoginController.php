<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Http\Resources\TenantResource;
use App\Http\Resources\UserResource;
use App\Models\Tenant;
use App\Models\User;
use App\Services\AuthLookupService;
use App\Services\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Hash;

final class LoginController extends Controller
{
    public function __invoke(
        LoginRequest $request,
        AuthLookupService $authLookup,
        TenantContext $tenantContext,
    ): JsonResponse {
        $credentials = $request->validated();

        $row = $authLookup->findByEmail((string) $credentials['email']);

        if ($row === null || ! Hash::check((string) $credentials['password'], (string) $row->password)) {
            return response()->json([
                'error' => [
                    'code' => 'UNAUTHENTICATED',
                    'message' => __('auth.failed'),
                ],
            ], 401);
        }

        if (! (bool) $row->is_active) {
            return response()->json([
                'error' => [
                    'code' => 'FORBIDDEN',
                    'message' => __('messages.errors.inactive_user'),
                ],
            ], 403);
        }

        $deviceName = $credentials['device_name']
            ?? $credentials['token_name']
            ?? 'api';
        $deviceName = trim((string) $deviceName);
        $deviceName = $deviceName === '' ? 'api' : $deviceName;

        return $tenantContext->run((string) $row->tenant_id, function () use ($row, $deviceName): JsonResponse {
            $user = User::query()->find((string) $row->id);
            $tenant = Tenant::query()->find((string) $row->tenant_id);

            if ($user === null || $tenant === null) {
                return response()->json([
                    'error' => [
                        'code' => 'FORBIDDEN',
                        'message' => __('messages.errors.invalid_tenant'),
                    ],
                ], 403);
            }

            $token = $user->createToken($deviceName);

            return response()->json([
                'data' => [
                    'token' => $token->plainTextToken,
                    'token_type' => 'Bearer',
                    'user' => new UserResource($user),
                    'tenant' => new TenantResource($tenant),
                ],
            ]);
        });
    }
}
