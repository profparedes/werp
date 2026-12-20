<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Enums\AuditAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\UpdateModuleSettingRequest;
use App\Http\Requests\Settings\UpdateModuleSettingsRequest;
use App\Http\Resources\ModuleSettingResource;
use App\Models\TenantModuleSetting;
use App\Services\AuditService;
use App\Services\TenantContext;
use App\Support\Catalog\ModuleCatalog;
use App\Support\Catalog\ModuleDefinition;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class SettingsModuleController extends Controller
{
    private const AUDIT_ENTITY_TYPE = 'tenant_module_settings';

    public function __construct(
        private readonly ModuleCatalog $catalog,
        private readonly TenantContext $tenantContext,
        private readonly AuditService $auditService,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $tenantId = $this->tenantId();
        $settings = TenantModuleSetting::query()
            ->where('tenant_id', $tenantId)
            ->get()
            ->keyBy('module_key');

        $data = array_map(
            function (ModuleDefinition $module) use ($settings, $request): array {
                /** @var TenantModuleSetting|null $setting */
                $setting = $settings->get($module->key->value);

                return $this->resourceFor($module, $setting)->toArray($request);
            },
            $this->catalog->all(),
        );

        return response()->json(['data' => $data]);
    }

    public function update(UpdateModuleSettingRequest $request, string $moduleKey): JsonResponse
    {
        $tenantId = $this->tenantId();
        $module = $this->catalog->get($moduleKey);
        $validated = $request->validated();

        $setting = DB::transaction(function () use ($tenantId, $moduleKey, $validated): TenantModuleSetting {
            $current = TenantModuleSetting::query()
                ->where('tenant_id', $tenantId)
                ->where('module_key', $moduleKey)
                ->first();

            [$before, $after] = $this->mergeState($current, $validated);

            return $this->persistModule($tenantId, $moduleKey, $before, $after);
        });

        return response()->json([
            'data' => $this->resourceFor($module, $setting)->toArray($request),
        ]);
    }

    public function batchUpdate(UpdateModuleSettingsRequest $request): JsonResponse
    {
        $tenantId = $this->tenantId();
        $modules = $request->validated('modules');

        DB::transaction(function () use ($tenantId, $modules): void {
            $existing = TenantModuleSetting::query()
                ->where('tenant_id', $tenantId)
                ->whereIn('module_key', array_column($modules, 'module_key'))
                ->get()
                ->keyBy('module_key');

            foreach ($modules as $item) {
                $moduleKey = (string) $item['module_key'];
                /** @var TenantModuleSetting|null $current */
                $current = $existing->get($moduleKey);

                [$before, $after] = $this->mergeState($current, $item);

                $this->persistModule($tenantId, $moduleKey, $before, $after);
            }
        });

        return $this->index($request);
    }

    private function tenantId(): string
    {
        $tenantId = $this->tenantContext->id();

        if ($tenantId === null) {
            throw new \LogicException('TenantContext não definido para configurações de módulos.');
        }

        return $tenantId;
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array{0: array{is_enabled: bool, hidden_columns: list<string>}, 1: array{is_enabled: bool, hidden_columns: list<string>}}
     */
    private function mergeState(?TenantModuleSetting $current, array $input): array
    {
        $before = [
            'is_enabled' => $current !== null ? (bool) $current->is_enabled : true,
            'hidden_columns' => $current !== null ? array_values($current->hidden_columns) : [],
        ];

        $after = [
            'is_enabled' => array_key_exists('is_enabled', $input)
                ? (bool) $input['is_enabled']
                : $before['is_enabled'],
            'hidden_columns' => array_key_exists('hidden_columns', $input)
                ? array_values(array_map('strval', $input['hidden_columns']))
                : $before['hidden_columns'],
        ];

        return [$before, $after];
    }

    /**
     * @param  array{is_enabled: bool, hidden_columns: list<string>}  $before
     * @param  array{is_enabled: bool, hidden_columns: list<string>}  $after
     */
    private function persistModule(string $tenantId, string $moduleKey, array $before, array $after): TenantModuleSetting
    {
        $setting = TenantModuleSetting::query()->updateOrCreate(
            [
                'tenant_id' => $tenantId,
                'module_key' => $moduleKey,
            ],
            [
                'is_enabled' => $after['is_enabled'],
                'hidden_columns' => $after['hidden_columns'],
            ],
        );

        $this->auditService->record(
            self::AUDIT_ENTITY_TYPE,
            null,
            $setting->wasRecentlyCreated ? AuditAction::Create : AuditAction::Update,
            [
                'module_key' => $moduleKey,
                'before' => $before,
                'after' => $after,
            ],
        );

        return $setting;
    }

    private function resourceFor(ModuleDefinition $module, ?TenantModuleSetting $setting): ModuleSettingResource
    {
        return new ModuleSettingResource(
            $module,
            $setting !== null ? (bool) $setting->is_enabled : true,
            $setting !== null ? array_values($setting->hidden_columns) : [],
        );
    }
}
