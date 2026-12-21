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
 * Base para Form Requests de CRUD de módulos.
 *
 * Fornece helpers para validar referências `exists` restritas ao tenant atual
 * (e a registros não deletados) e unicidade por tenant. A autorização via
 * Policy é feita pelo BaseCrudController antes de validar a requisição; um
 * módulo pode sobrescrever `authorize()` se precisar de regra extra.
 */
abstract class CrudFormRequest extends FormRequest
{
    /**
     * Model Eloquent manipulado por este Form Request.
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
     * Identificador do registro da rota `{id}` (útil no Update para ignorar o
     * próprio registro nas regras de unicidade).
     */
    protected function currentRecordId(): ?string
    {
        $id = $this->route('id');

        return is_string($id) && $id !== '' ? $id : null;
    }

    /**
     * Referência existente no tenant atual e não deletada (soft delete).
     */
    protected function tenantExistsRule(string $table, string $column = 'id'): Exists
    {
        return Rule::exists($table, $column)
            ->where('tenant_id', $this->tenantId())
            ->whereNull('deleted_at');
    }

    /**
     * Unicidade por tenant. Não ignora registros soft-deleted de propósito:
     * as constraints únicas das tabelas de domínio não são parciais, então o
     * registro deletado continua ocupando o valor.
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
