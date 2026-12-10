<?php

namespace App\Services;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class HolidayCalendar
{
    private array $manifest;
    private array $data = [];
    private string $directory;

    public function __construct(?FrontendAssets $assets = null)
    {
        $this->directory = ($assets ?? new FrontendAssets)->holidayCalendarDirectory();
        $this->manifest = $this->read('manifest');
    }

    private function read(string $name): array
    {
        $contents = file_get_contents($this->directory."/$name.json");
        if (isset($this->manifest) && hash('sha256', $contents) !== $this->manifest['files'][$name]) {
            throw new RuntimeException("Holiday calendar checksum mismatch for $name");
        }

        return json_decode($contents, true, flags: JSON_THROW_ON_ERROR);
    }

    public function revision(): string
    {
        // Bump the prefix if the XML representation changes without a catalog change.
        return '1-'.$this->manifest['checksum'];
    }

    public function storageReady(): bool
    {
        if (! Schema::hasColumn('holiday_calendar_refreshes', 'pending_contexts')) {
            return false;
        }
        if (DB::connection()->getDriverName() !== 'pgsql') {
            return true;
        }

        // Like the dialplan template catalog, wait for the inbound table copies.
        // The rebuilt XML and the owner's progress must replicate in the same order.
        return (bool) DB::scalar(<<<'SQL'
            WITH required(name) AS (VALUES ('v_dialplans'), ('business_hours'), ('business_hour_holidays'),
                ('business_hour_periods'), ('holiday_calendar_refreshes'))
            SELECT (
                NOT EXISTS (SELECT FROM pg_subscription WHERE subdbid = (SELECT oid FROM pg_database WHERE datname = current_database()))
                OR EXISTS (SELECT FROM pg_subscription_rel WHERE srrelid = to_regclass('v_dialplans'))
            ) AND NOT EXISTS (
                SELECT FROM pg_subscription_rel AS member
                JOIN pg_subscription AS subscription ON subscription.oid = member.srsubid
                WHERE member.srrelid IN (SELECT to_regclass(name) FROM required)
                AND (NOT subscription.subenabled OR EXISTS (
                    SELECT FROM required WHERE NOT EXISTS (
                        SELECT FROM pg_subscription_rel AS copied
                        WHERE copied.srsubid = member.srsubid
                        AND copied.srrelid = to_regclass(required.name) AND copied.srsubstate = 'r'
                    )
                ))
            )
            SQL);
    }

    public function countries(): array
    {
        return collect($this->manifest['countries'])->map(fn ($country, $code) => [
            'value' => $code, 'label' => $country['name'],
        ])->sortBy('label')->values()->all();
    }

    public function options(string $country, ?string $region, string $timezone): array
    {
        $definition = $this->manifest['countries'][$country] ?? null;
        if (! $definition) {
            throw ValidationException::withMessages(['country' => __('Choose a country.')]);
        }
        if ($region !== null && $region !== '' && ! array_key_exists($region, $definition['regions'])) {
            throw ValidationException::withMessages(['region' => __('Choose a region in this country.')]);
        }

        $data = $this->data[$country] ??= $this->read($country);
        $year = CarbonImmutable::now($timezone)->year;
        $dates = [];
        $names = [];
        foreach ($data['regions'][$region ?? ''] as $row) {
            [$date, $id] = $row;
            $names[$id] = $data['names'][$id];
            $dateYear = (int) substr($date, 0, 4);
            if ($dateYear >= $year && $dateYear <= $year + 3) {
                $dates[] = ['date' => $date, 'id' => $id, 'start' => $row[2] ?? null];
            }
        }
        asort($names, SORT_NATURAL | SORT_FLAG_CASE);

        return [
            'regions' => collect($definition['regions'])->map(fn ($label, $code) => [
                'value' => (string) $code, 'label' => $label,
            ])->sortBy('label')->values()->all(),
            'names' => (object) $names, 'dates' => $dates, 'timezone' => $timezone,
            'first_year' => max($year, $this->manifest['first_year']),
            'last_year' => min($year + 3, $this->manifest['last_year']),
        ];
    }

    public function selection(array $data, ?array $previous = null): array
    {
        $country = $data['country'];
        $region = $data['region'] ?? null;
        $options = $this->options($country, $region, 'UTC');
        $ids = $data['mode'] === 'selected' ? $data['holiday_ids'] : [];
        $names = (array) $options['names'];
        if (($previous['country'] ?? null) === $country && ($previous['region'] ?? null) === $region) {
            $names += $previous['holidays'] ?? [];
        }
        if (array_diff($ids, array_keys($names))) {
            throw ValidationException::withMessages(['holiday_ids' => __('Choose holidays from this calendar.')]);
        }

        return ['country' => $country, 'region' => $region, 'mode' => $data['mode'],
            'holidays' => array_intersect_key($names, array_flip($ids))];
    }

    public function title(array $selection): string
    {
        $country = $this->manifest['countries'][$selection['country']];
        return implode(' · ', array_filter([$country['name'], $country['regions'][$selection['region'] ?? ''] ?? null]));
    }

    public function conditions(array $selection, string $timezone): array
    {
        $conditions = [];
        foreach ($this->options($selection['country'], $selection['region'], $timezone)['dates'] as $row) {
            if ($row['start'] === 'unconfirmed' || ($selection['mode'] === 'selected'
                && ! array_key_exists($row['id'], $selection['holidays']))) {
                continue;
            }
            // Several holidays can share one date and destination. Keep the earliest opening of the holiday window.
            $date = $row['date'];
            $start = $row['start'] ?? '00:00';
            $conditions[$date] = min($conditions[$date] ?? $start, $start);
        }

        return $conditions;
    }
}
