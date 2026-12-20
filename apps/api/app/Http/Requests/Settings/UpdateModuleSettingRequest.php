<?php

declare(strict_types=1);

namespace App\Http\Requests\Settings;

use App\Support\Catalog\ModuleCatalog;
use App\Support\Catalog\ModuleKey;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

final class UpdateModuleSettingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Gate::allows('manage-module-settings');
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'module_key' => (string) $this->route('moduleKey'),
        ]);
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        $catalog = app(ModuleCatalog::class);
        $moduleKey = (string) $this->input('module_key');

        $rules = [
            'module_key' => ['required', 'string', Rule::in(ModuleKey::values())],
            'is_enabled' => ['sometimes', 'boolean'],
            'hidden_columns' => ['sometimes', 'array'],
        ];

        if ($catalog->exists($moduleKey)) {
            $rules['hidden_columns.*'] = [
                'string',
                'distinct',
                Rule::in($catalog->hideableColumnKeys($moduleKey)),
            ];
        } else {
            $rules['hidden_columns.*'] = ['string'];
        }

        return $rules;
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'module_key' => 'módulo',
            'is_enabled' => 'ativo',
            'hidden_columns' => 'colunas ocultas',
            'hidden_columns.*' => 'coluna oculta',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'hidden_columns.*.in' => 'A coluna selecionada não existe no módulo ou não pode ser ocultada.',
        ];
    }

    /**
     * @return list<callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if (! array_key_exists('is_enabled', $this->all()) && ! array_key_exists('hidden_columns', $this->all())) {
                    $validator->errors()->add(
                        'is_enabled',
                        'Informe ao menos um dos campos is_enabled ou hidden_columns.'
                    );
                }
            },
        ];
    }
}
