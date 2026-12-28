<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\TimelineRequest;
use App\Services\TimelineService;
use Illuminate\Http\JsonResponse;

final class TimelineController extends Controller
{
    public function __construct(private readonly TimelineService $timelineService) {}

    public function __invoke(TimelineRequest $request): JsonResponse
    {
        $validated = $request->validated();

        return response()->json([
            'data' => $this->timelineService->timeline(
                $validated['module'] ?? null,
                $validated['bucket'] ?? null,
            ),
        ]);
    }
}
