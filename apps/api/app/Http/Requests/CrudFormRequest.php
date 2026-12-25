<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Services\TenantContext;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Exists;
use Illuminate\Validation\Rules\Unique;
use LogicException;

/**
 * Base for module CRUD Form Requests.
 *
 * Provides helpers to validate tenant-scoped `exists` references (non-deleted
 * records) and per-tenant uniqueness. Policy authorization is performed by
 * BaseCrudController before request validation; a module may override
 * `authorize()` for extra rules.
 */
abstract class CrudFormRequest extends FormRequest
{
    /**
     * Eloquent model handled by this Form Request.
     *
     * @return class-string<Model>
     */
    abstract protected function modelClass(): string;

    public function authorize(): bool
    {
        return true;
    }

    protected function tenantId(): string
    {
        $tenantId = app(TenantContext::class)->id() ?? $this->user()?->tenant_id;

        if (! is_string($tenantId) || $tenantId === '') {
            throw new LogicException('TenantContext não definido para validar a requisição.');
        }

        return $tenantId;
    }

    /**
     * Route `{id}` record identifier (useful on Update to ignore the current
     * record in uniqueness rules).
     */
    protected function currentRecordId(): ?string
    {
        $id = $this->route('id');

        return is_string($id) && $id !== '' ? $id : null;
    }

    /**
     * Existing, non-deleted reference in the current tenant (soft delete).
     */
    protected function tenantExistsRule(string $table, string $column = 'id'): Exists
    {
        return Rule::exists($table, $column)
            ->where('tenant_id', $this->tenantId())
            ->whereNull('deleted_at');
    }

    /**
     * Per-tenant uniqueness. Intentionally does not ignore soft-deleted records:
     * domain table unique constraints are not partial, so deleted records still
     * occupy the value.
     */
    protected function tenantUniqueRule(string $table, string $column, ?string $ignoreId = null): Unique
    {
        $rule = Rule::unique($table, $column)->where('tenant_id', $this->tenantId());

        if ($ignoreId !== null && $ignoreId !== '') {
            $rule->ignore($ignoreId, 'id');
        }

        return $rule;
    }
}
