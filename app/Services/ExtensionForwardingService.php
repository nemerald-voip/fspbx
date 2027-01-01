<?php

namespace App\Services;

use App\Models\Extensions;
use App\Models\FollowMe;
use App\Models\FollowMeDestinations;
use Illuminate\Validation\ValidationException;

/**
 * Reads and writes call forwarding and follow me for one extension. Everything is resolved
 * from the extension's own domain, because API requests have no web session.
 */
class ExtensionForwardingService
{
    /** Each API field and the permission the web app requires to change it. */
    public const PERMISSIONS = [
        'forward_all' => 'extension_forward_all',
        'forward_busy' => 'extension_forward_busy',
        'forward_no_answer' => 'extension_forward_no_answer',
        'forward_user_not_registered' => 'extension_forward_not_registered',
        'follow_me' => 'extension_call_sequence',
    ];

    /** @return array<int, string> */
    public static function forwardingTypes(): array
    {
        return array_values(array_diff(array_keys(self::PERMISSIONS), ['follow_me']));
    }

    public function read(Extensions $extension): array
    {
        $routing = new CallRoutingOptionsService((string) $extension->domain_uuid);
        $data = [];

        foreach (self::forwardingTypes() as $type) {
            $destination = $extension->{"{$type}_destination"};
            $option = filled($destination) ? $routing->reverseEngineerForwardAction($destination) : null;

            $data[$type] = [
                'enabled' => $this->isTrue($extension->{"{$type}_enabled"}),
                'action' => $option['type'] ?? null,
                'target' => filled($destination) ? (string) ($option['extension'] ?? $destination) : null,
            ];
        }

        $followMe = $this->followMe($extension);
        $data['follow_me'] = [
            'enabled' => $this->isTrue($extension->follow_me_enabled),
            'destinations' => $followMe
                ? $followMe->followMeDestinations()->orderBy('follow_me_order')->get()
                    ->map(fn (FollowMeDestinations $row) => [
                        'destination' => (string) $row->follow_me_destination,
                        'delay' => (int) $row->follow_me_delay,
                        'timeout' => (int) $row->follow_me_timeout,
                        'prompt' => $this->isTrue($row->follow_me_prompt),
                    ])->all()
                : [],
        ];

        return $data;
    }

    /** Extension columns for the forwarding fields that were sent. Omitted parts keep their stored value. */
    public function forwardingColumns(Extensions $extension, array $inputs): array
    {
        $columns = [];

        foreach (self::forwardingTypes() as $type) {
            $input = $inputs[$type] ?? null;
            if (! $input) {
                continue;
            }

            if (array_key_exists('enabled', $input)) {
                $columns["{$type}_enabled"] = $this->text($input['enabled']);
            }
            if (array_key_exists('target', $input)) {
                $columns["{$type}_destination"] = CallRoutingOptionsService::forwardingTarget($input['action'], (string) $input['target']);
            }

            if ($this->isTrue($columns["{$type}_enabled"] ?? $extension->{"{$type}_enabled"})
                && blank($columns["{$type}_destination"] ?? $extension->{"{$type}_destination"})) {
                throw ValidationException::withMessages([
                    "{$type}.target" => __('A target must be provided when action is selected.'),
                ]);
            }
        }

        return $columns;
    }

    public function assertFollowMeIsUsable(Extensions $extension, array $input): void
    {
        $enabled = $this->isTrue($input['enabled'] ?? $extension->follow_me_enabled);
        $hasDestinations = array_key_exists('destinations', $input)
            ? $input['destinations'] !== []
            : (bool) $this->followMe($extension)?->followMeDestinations()->exists();

        if ($enabled && ! $hasDestinations) {
            throw ValidationException::withMessages([
                'follow_me.destinations' => 'Add at least one destination before turning follow me on.',
            ]);
        }
    }

    /**
     * Save the follow me rows and return the extension columns that point to them.
     * Call this inside the transaction that also saves the extension.
     */
    public function saveFollowMe(Extensions $extension, array $input, ?string $userUuid = null): array
    {
        $enabled = $this->text($input['enabled'] ?? $extension->follow_me_enabled);
        // These models default to the session's domain and user, so both are always set here.
        $followMe = $this->followMe($extension) ?? new FollowMe([
            'domain_uuid' => $extension->domain_uuid,
            'insert_user' => $userUuid,
        ]);
        $followMe->follow_me_enabled = $enabled;
        $followMe->save();

        if (array_key_exists('destinations', $input)) {
            $followMe->followMeDestinations()->delete();

            foreach (array_values($input['destinations']) as $index => $destination) {
                (new FollowMeDestinations([
                    'domain_uuid' => $extension->domain_uuid,
                    'follow_me_uuid' => $followMe->follow_me_uuid,
                    'follow_me_destination' => (string) $destination['destination'],
                    'follow_me_delay' => (int) ($destination['delay'] ?? 0),
                    'follow_me_timeout' => (int) ($destination['timeout'] ?? 30),
                    // The call scripts ask for confirmation only when this is "1".
                    'follow_me_prompt' => $this->isTrue($destination['prompt'] ?? false) ? '1' : 'false',
                    'follow_me_order' => $index + 1,
                    'insert_user' => $userUuid,
                ]))->save();
            }
        }

        return ['follow_me_uuid' => $followMe->follow_me_uuid, 'follow_me_enabled' => $enabled];
    }

    private function followMe(Extensions $extension): ?FollowMe
    {
        if (blank($extension->follow_me_uuid)) {
            return null;
        }

        return FollowMe::query()
            ->where('domain_uuid', $extension->domain_uuid)
            ->whereKey($extension->follow_me_uuid)
            ->first();
    }

    private function isTrue(mixed $value): bool
    {
        return filter_var($value, FILTER_VALIDATE_BOOLEAN);
    }

    private function text(mixed $value): string
    {
        return $this->isTrue($value) ? 'true' : 'false';
    }
}
