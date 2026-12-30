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
            'module_key' => __('messages.attributes.settings.module_key'),
            'is_enabled' => __('messages.attributes.settings.is_enabled'),
            'hidden_columns' => __('messages.attributes.settings.hidden_columns'),
            'hidden_columns.*' => __('messages.attributes.settings.hidden_column'),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'hidden_columns.*.in' => __('messages.validation.settings.hidden_columns_not_allowed'),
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
                        __('messages.validation.settings.at_least_one_field')
                    );
                }
            },
        ];
    }
}
