<?php

declare(strict_types=1);

namespace App\Http\Requests\Settings;

use App\Support\Catalog\ModuleCatalog;
use App\Support\Catalog\ModuleKey;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

final class UpdateModuleSettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Gate::allows('manage-module-settings');
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        $catalog = app(ModuleCatalog::class);
        $rules = [
            'modules' => ['required', 'array', 'min:1', 'max:'.count($catalog->all())],
            'modules.*' => ['required', 'array'],
            'modules.*.module_key' => ['required', 'string', 'distinct', Rule::in(ModuleKey::values())],
            'modules.*.is_enabled' => ['sometimes', 'boolean'],
            'modules.*.hidden_columns' => ['sometimes', 'array'],
        ];

        $modules = $this->input('modules');

        if (is_array($modules)) {
            foreach ($modules as $index => $item) {
                if (! is_array($item)) {
                    continue;
                }

                $moduleKey = $item['module_key'] ?? null;

                if (is_string($moduleKey) && $catalog->exists($moduleKey)) {
                    $rules["modules.$index.hidden_columns.*"] = [
                        'string',
                        'distinct',
                        Rule::in($catalog->hideableColumnKeys($moduleKey)),
                    ];
                } else {
                    $rules["modules.$index.hidden_columns.*"] = ['string'];
                }
            }
        }

        return $rules;
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'modules' => 'módulos',
            'modules.*.module_key' => 'módulo',
            'modules.*.is_enabled' => 'ativo',
            'modules.*.hidden_columns' => 'colunas ocultas',
            'modules.*.hidden_columns.*' => 'coluna oculta',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'modules.*.module_key.distinct' => 'O mesmo módulo não pode aparecer mais de uma vez no lote.',
            'modules.*.hidden_columns.*.in' => 'A coluna selecionada não existe no módulo ou não pode ser ocultada.',
        ];
    }

    /**
     * @return list<callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $modules = $this->input('modules');

                if (! is_array($modules)) {
                    return;
                }

                foreach ($modules as $index => $item) {
                    if (! is_array($item)) {
                        continue;
                    }

                    if (! array_key_exists('is_enabled', $item) && ! array_key_exists('hidden_columns', $item)) {
                        $validator->errors()->add(
                            "modules.$index",
                            'Informe ao menos um dos campos is_enabled ou hidden_columns.'
                        );
                    }
                }
            },
        ];
    }
}
