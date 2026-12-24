<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\ExpirationAlertService;
use Illuminate\Http\JsonResponse;

final class JobController extends Controller
{
    public function __construct(private readonly ExpirationAlertService $expirationAlertService) {}

    public function __invoke(): JsonResponse
    {
        return response()->json($this->expirationAlertService->run());
    }
}
