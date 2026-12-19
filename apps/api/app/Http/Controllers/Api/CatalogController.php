<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Support\Catalog\ModuleCatalog;
use App\Support\Catalog\ModuleDefinition;
use Illuminate\Http\JsonResponse;

final class CatalogController extends Controller
{
    public function __invoke(ModuleCatalog $catalog): JsonResponse
    {
        return response()->json([
            'data' => array_map(
                static fn (ModuleDefinition $module): array => $module->toArray(),
                $catalog->all(),
            ),
        ]);
    }
}
