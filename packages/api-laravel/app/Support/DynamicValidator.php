<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Validation\Rule;

final class DynamicValidator
{
    public const FIELD_TYPES = [
        'string', 'integer', 'decimal', 'boolean',
        'date', 'select', 'longtext', 'email', 'clave',
    ];

    public const MAX_SCHEMA_FIELDS = 100;
    public const MAX_SELECT_OPTIONS = 50;

    /**
     * Build Laravel validation rules from a VirtualEntity schema_definition.
     * Pass $partial = true for update operations (all fields become optional).
     */
    public static function rulesFromSchema(array $schema, bool $partial = false): array
    {
        $rules = [];

        foreach ($schema as $field) {
            $presence = $partial
                ? ['sometimes', 'nullable']
                : [($field['required'] ?? false) ? 'required' : 'nullable'];

            $rules[$field['name']] = [...$presence, ...self::typeRules($field)];
        }

        return $rules;
    }

    private static function typeRules(array $field): array
    {
        return match ($field['type']) {
            'integer'  => ['integer'],
            'decimal'  => ['numeric'],
            'boolean'  => ['boolean'],
            'date'     => ['date'],
            'email'    => ['email', 'max:255'],
            'select'   => [Rule::in($field['options'] ?? [])],
            'string'   => ['string', 'max:65535'],
            'longtext' => ['string'],
            'clave'    => ['string', 'max:20'],
            default    => ['string'],
        };
    }
}
