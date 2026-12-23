<?php

namespace App\Services\MobileApps;

use App\Models\DefaultSettings;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * Mobile App Settings screens edit Default Settings without exposing raw rows.
 * Shared settings apply to every app; each provider declares its own sections.
 */
class MobileAppSettings
{
    public const SHARED = 'shared';

    public function __construct(private MobileAppProviderRegistry $providers) {}

    public function sections(string $scope): array
    {
        if ($scope === self::SHARED) {
            return $this->sharedSections();
        }
        abort_unless(array_key_exists($scope, $this->providers->labels()), 404);

        return $this->providers->driver($scope)->settingsSections();
    }

    private function fields(array $sections): array
    {
        return collect($sections)->flatMap(fn ($section) => $section['fields'])->keyBy('name')->all();
    }

    /** Field definitions and current values. Secrets only report whether one is saved. */
    public function form(string $scope): array
    {
        $sections = $this->sections($scope);
        $fields = $this->fields($sections);
        $custom = $scope === self::SHARED ? [] : $this->providers->driver($scope)->customSettings();
        $stored = $this->stored($fields);
        $values = $saved = [];
        foreach ($fields as $name => $field) {
            $value = $field['storage'] === 'custom' ? ($custom[$name] ?? null) : ($stored[$name] ?? null);
            if ($field['type'] === 'secret') {
                $saved[$name] = filled($value);
                $values[$name] = '';
                continue;
            }
            $values[$name] = $this->cast($field, $value ?? $field['default']);
        }

        $public = ['name', 'type', 'label', 'description', 'placeholder', 'text', 'columns', 'disabled'];

        return [
            'sections' => array_map(fn ($section) => [
                'name' => $section['name'],
                'label' => $section['label'],
                'description' => $section['description'],
                'fields' => array_map(fn ($field) => array_intersect_key($field, array_flip($public)) + [
                    'items' => $field['items'] === null ? null : collect($field['items'])
                        ->map(fn ($label, $value) => ['value' => (string) $value, 'label' => $label])->values()->all(),
                    'saved' => $saved[$field['name']] ?? false,
                ], $section['fields']),
            ], $sections),
            'values' => $values,
        ];
    }

    public function save(string $scope, array $input): void
    {
        $fields = $this->fields($this->sections($scope));
        $rules = $attributes = [];
        foreach ($fields as $name => $field) {
            $rules += $field['rules'];
            $attributes[$name] = $field['label'];
        }
        $data = Validator::make($input, $rules, [], $attributes)->validate();

        $provider = $data['mobile_app_provider'] ?? null;
        if ($scope === self::SHARED && $provider && $provider !== $this->providers->globalDefault()
            && ! $this->providers->driver($provider)->configured()) {
            throw ValidationException::withMessages(['mobile_app_provider' => __('Connect :app before making it the default.', [
                'app' => $this->providers->labels()[$provider],
            ])]);
        }

        DB::transaction(function () use ($scope, $fields, $data) {
            $custom = [];
            foreach ($fields as $name => $field) {
                if (! array_key_exists($name, $data)) {
                    continue;
                }
                if ($field['storage'] === 'custom') {
                    $custom[$name] = $data[$name];
                } elseif ($field['type'] !== 'secret' || filled($data[$name])) {
                    $this->write($field, $data[$name]);
                }
            }
            if ($scope !== self::SHARED) {
                $this->providers->driver($scope)->saveCustomSettings($custom);
            }
        });
    }

    /** An enabled mobile_apps default, or the fallback when it is missing or blank. */
    public static function value(string $key, ?string $fallback = null): ?string
    {
        $value = DefaultSettings::where('default_setting_category', 'mobile_apps')
            ->where('default_setting_subcategory', $key)
            ->where('default_setting_enabled', true)
            ->value('default_setting_value');

        return filled($value) ? (string) $value : $fallback;
    }

    /** Update every row for this key so duplicate defaults cannot disagree. A null value keeps the stored one. */
    public static function store(string $category, string $key, string $settingName, ?string $value, bool $enabled = true): void
    {
        $rows = DefaultSettings::where('default_setting_category', $category)->where('default_setting_subcategory', $key);
        if ((clone $rows)->exists()) {
            $rows->update(['default_setting_enabled' => $enabled] + ($value === null ? [] : ['default_setting_value' => $value]));
        } elseif ($enabled) {
            DefaultSettings::create([
                'default_setting_category' => $category,
                'default_setting_subcategory' => $key,
                'default_setting_name' => $settingName,
                'default_setting_value' => (string) $value,
                'default_setting_enabled' => true,
                'default_setting_description' => '',
            ]);
        }
    }

    private function write(array $field, mixed $value): void
    {
        $value = match ($field['type']) {
            'toggle' => $value ? 'true' : 'false',
            'pages' => json_encode(array_map(fn ($page) => ['title' => $page['title'], 'url' => $page['url']],
                array_values($value ?? [])), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
            default => trim((string) $value),
        };
        $enabled = ! ($field['blank'] === 'disable' && $value === '');
        self::store($field['category'], $field['name'], $field['setting_name'], $enabled ? $value : null, $enabled);
    }

    private function stored(array $fields): array
    {
        $fields = array_filter($fields, fn ($field) => $field['storage'] === 'default');
        if (! $fields) {
            return [];
        }

        $rows = DefaultSettings::where('default_setting_enabled', true)
            ->whereIn('default_setting_category', array_unique(array_column($fields, 'category')))
            ->whereIn('default_setting_subcategory', array_keys($fields))
            ->get(['default_setting_category', 'default_setting_subcategory', 'default_setting_value']);

        $values = [];
        foreach ($rows as $row) {
            $field = $fields[$row->default_setting_subcategory];
            if ($field['category'] === $row->default_setting_category) {
                $values[$field['name']] ??= $row->default_setting_value;
            }
        }

        return $values;
    }

    private function cast(array $field, mixed $value): mixed
    {
        return match ($field['type']) {
            'toggle' => $value === true || in_array(strtolower(trim((string) $value)), ['true', 't', '1', 'yes', 'on'], true),
            'pages' => $this->pages($value),
            'codecs' => $value,
            // A stored value that is no longer a valid choice shows the default instead of an empty select.
            'select' => $this->choice($field, $value) ?? $this->choice($field, $field['default']),
            default => $value === null ? '' : (string) $value,
        };
    }

    private function choice(array $field, mixed $value): ?string
    {
        $keys = array_map('strval', array_keys($field['items'] ?? []));
        foreach ([(string) $value, strtolower(trim((string) $value))] as $candidate) {
            if (in_array($candidate, $keys, true)) {
                return $candidate;
            }
        }

        return null;
    }

    private function pages(mixed $value): array
    {
        $pages = is_array($value) ? $value : json_decode((string) $value, true);

        return is_array($pages) ? array_values(array_map(fn ($page) => [
            'title' => (string) ($page['title'] ?? ''),
            'url' => (string) ($page['url'] ?? ''),
        ], array_filter($pages, 'is_array'))) : [];
    }

    private function sharedSections(): array
    {
        return [
            SettingField::section('new_users', __('New app users'), [
                SettingField::make('mobile_app_provider', 'select', __('App for new users'), [
                    'items' => $this->providers->labels(),
                    'default' => 'ringotel',
                    'columns' => 6,
                    'description' => __('Used by accounts without an override. Existing users keep their app.'),
                ]),
            ]),
            SettingField::section('welcome_email', __('Welcome email'), [
                SettingField::make('dont_send_user_credentials', 'toggle', __('Send a one-time password link instead of credentials'), [
                    'default' => false,
                    'description' => __('The email shows the username and a link that reveals the password once.'),
                ]),
            ], __('Download links are set on each app’s settings screen.')),
            SettingField::section('user_limit', __('User limit'), [
                SettingField::make('mobile_app_users', 'number', __('Active app users per account'), [
                    'category' => 'limit',
                    'setting_name' => 'numeric',
                    'blank' => 'disable',
                    'columns' => 6,
                    'placeholder' => __('No limit'),
                    'description' => __('Counts active users of every app. Accounts can set their own limit.'),
                ]),
                SettingField::make('mobile_app_users_limit_error', 'text', __('Message when the limit is reached'), [
                    'category' => 'limit',
                    'blank' => 'disable',
                    'placeholder' => __('Mobile app user limit reached.'),
                ]),
            ]),
        ];
    }
}
