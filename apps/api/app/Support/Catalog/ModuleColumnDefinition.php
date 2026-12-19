<?php

declare(strict_types=1);

namespace App\Support\Catalog;

use InvalidArgumentException;

/**
 * Definição imutável de uma coluna do catálogo.
 *
 * Colunas obrigatórias nunca são ocultáveis. Colunas opcionais são ocultáveis
 * por padrão; `default_hidden` define apenas o estado inicial sugerido.
 */
final readonly class ModuleColumnDefinition
{
    public bool $hideable;

    /**
     * @param  list<ModuleColumnOption>  $options
     */
    public function __construct(
        public string $key,
        public string $label,
        public ModuleColumnType $type,
        public bool $required = false,
        ?bool $hideable = null,
        public array $options = [],
        public ?ModuleKey $referenceModule = null,
        public bool $defaultHidden = false,
    ) {
        $this->hideable = $hideable ?? ! $required;

        if ($this->required && $this->hideable) {
            throw new InvalidArgumentException(
                sprintf('A coluna obrigatória "%s" não pode ser ocultável.', $this->key)
            );
        }

        if ($this->defaultHidden && ! $this->hideable) {
            throw new InvalidArgumentException(
                sprintf('A coluna "%s" não pode iniciar oculta porque não é ocultável.', $this->key)
            );
        }

        if ($this->type === ModuleColumnType::Select && $this->options === []) {
            throw new InvalidArgumentException(
                sprintf('A coluna select "%s" precisa de ao menos uma opção.', $this->key)
            );
        }

        if ($this->type !== ModuleColumnType::Select && $this->options !== []) {
            throw new InvalidArgumentException(
                sprintf('Somente colunas select podem declarar opções ("%s").', $this->key)
            );
        }

        if ($this->type === ModuleColumnType::Reference && $this->referenceModule === null) {
            throw new InvalidArgumentException(
                sprintf('A coluna de referência "%s" precisa de reference_module.', $this->key)
            );
        }

        if ($this->type !== ModuleColumnType::Reference && $this->referenceModule !== null) {
            throw new InvalidArgumentException(
                sprintf('Somente colunas de referência podem declarar reference_module ("%s").', $this->key)
            );
        }
    }

    public static function text(
        string $key,
        string $label,
        bool $required = false,
        ?bool $hideable = null,
        bool $defaultHidden = false,
    ): self {
        return new self($key, $label, ModuleColumnType::Text, $required, $hideable, defaultHidden: $defaultHidden);
    }

    public static function textarea(
        string $key,
        string $label,
        bool $required = false,
        ?bool $hideable = null,
        bool $defaultHidden = false,
    ): self {
        return new self($key, $label, ModuleColumnType::Textarea, $required, $hideable, defaultHidden: $defaultHidden);
    }

    public static function date(
        string $key,
        string $label,
        bool $required = false,
        ?bool $hideable = null,
        bool $defaultHidden = false,
    ): self {
        return new self($key, $label, ModuleColumnType::Date, $required, $hideable, defaultHidden: $defaultHidden);
    }

    public static function number(
        string $key,
        string $label,
        bool $required = false,
        ?bool $hideable = null,
        bool $defaultHidden = false,
    ): self {
        return new self($key, $label, ModuleColumnType::Number, $required, $hideable, defaultHidden: $defaultHidden);
    }

    public static function boolean(
        string $key,
        string $label,
        bool $required = false,
        ?bool $hideable = null,
        bool $defaultHidden = false,
    ): self {
        return new self($key, $label, ModuleColumnType::Boolean, $required, $hideable, defaultHidden: $defaultHidden);
    }

    /**
     * @param  list<ModuleColumnOption>  $options
     */
    public static function select(
        string $key,
        string $label,
        array $options,
        bool $required = false,
        ?bool $hideable = null,
        bool $defaultHidden = false,
    ): self {
        return new self($key, $label, ModuleColumnType::Select, $required, $hideable, $options, defaultHidden: $defaultHidden);
    }

    public static function reference(
        string $key,
        string $label,
        ModuleKey $module,
        bool $required = false,
        ?bool $hideable = null,
        bool $defaultHidden = false,
    ): self {
        return new self($key, $label, ModuleColumnType::Reference, $required, $hideable, referenceModule: $module, defaultHidden: $defaultHidden);
    }

    /**
     * @return array{
     *     key: string,
     *     label: string,
     *     type: string,
     *     required: bool,
     *     hideable: bool,
     *     options: list<array{value: string, label: string}>,
     *     reference_module: string|null,
     *     default_hidden: bool
     * }
     */
    public function toArray(): array
    {
        return [
            'key' => $this->key,
            'label' => $this->label,
            'type' => $this->type->value,
            'required' => $this->required,
            'hideable' => $this->hideable,
            'options' => array_map(
                static fn (ModuleColumnOption $option): array => $option->toArray(),
                $this->options,
            ),
            'reference_module' => $this->referenceModule?->value,
            'default_hidden' => $this->defaultHidden,
        ];
    }
}
