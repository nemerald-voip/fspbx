<?php

namespace App\Services\MobileApps;

use Illuminate\Validation\Rule;

/**
 * Describes one Default Settings value on a Mobile App Settings screen.
 * The screen, its validation and its storage are all built from these arrays.
 */
final class SettingField
{
    public const CODECS = [
        'G.711 Ulaw' => 'g711u_enabled',
        'G.711 Alaw' => 'g711a_enabled',
        'G.722' => 'g722_enabled',
        'G.729' => 'g729_enabled',
        'Opus' => 'opus_enabled',
    ];

    /**
     * Types: text, url, number, secret, select, toggle, pages, codecs.
     * storage "default" writes v_default_settings (category, name); "custom" is saved by the provider.
     * blank "disable" turns the row off when the field is cleared instead of storing an empty value.
     */
    public static function make(string $name, string $type, string $label, array $options = []): array
    {
        $field = $options + [
            'name' => $name,
            'type' => $type,
            'label' => $label,
            'category' => 'mobile_apps',
            'setting_name' => $type === 'toggle' ? 'boolean' : 'text',
            'storage' => 'default',
            'blank' => 'store',
            'default' => null,
            'description' => null,
            'placeholder' => null,
            'text' => null,
            'items' => null,
            'columns' => 12,
            'disabled' => false,
            'min' => 0,
            'max' => 1000000,
        ];
        $field['rules'] ??= self::rules($field);

        return $field;
    }

    public static function section(string $name, string $label, array $fields, ?string $description = null): array
    {
        return ['name' => $name, 'label' => $label, 'description' => $description, 'fields' => $fields];
    }

    private static function rules(array $field): array
    {
        $name = $field['name'];

        return match ($field['type']) {
            'toggle' => [$name => ['boolean']],
            'number' => [$name => ['nullable', 'integer', 'min:'.$field['min'], 'max:'.$field['max']]],
            'url' => [$name => ['nullable', 'url', 'max:2048']],
            'secret' => [$name => ['nullable', 'string', 'max:4096']],
            'select' => [$name => ['sometimes', 'required', Rule::in(array_map('strval', array_keys($field['items'] ?? [])))]],
            'pages' => [
                $name => ['nullable', 'array', 'max:20'],
                $name.'.*.title' => ['required', 'string', 'max:100'],
                $name.'.*.url' => ['required', 'string', 'max:2048', 'starts_with:http://,https://'],
            ],
            'codecs' => [
                $name => ['sometimes', 'required', 'array', 'size:'.count(self::CODECS)],
                $name.'.*.name' => ['required', 'distinct', Rule::in(array_keys(self::CODECS))],
                $name.'.*.enabled' => ['boolean'],
            ],
            default => [$name => ['nullable', 'string', 'max:255']],
        };
    }
}
