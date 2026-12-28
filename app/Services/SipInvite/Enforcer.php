<?php

namespace App\Services\SipInvite;

use App\Services\SipFirewallRules;
use App\Services\SipFirewallTrust;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

final class Enforcer
{
    // Bound INPUT traversal and the number of new rules to install in a single pass.
    public const MAX_BLOCKS = 256;
    public const BATCH = 8;
    private array $blocked = [];

    public function __construct(private SipFirewallTrust $trust, private SipFirewallRules $rules) {}

    public function blockedIps(): array
    {
        return array_keys($this->blocked);
    }

    public static function cacheKey(string $key): string
    {
        return 'sip-firewall:invite:'.gethostname().':'.$key;
    }

    public function reconcile(array $local): void
    {
        $active = [];
        foreach ($this->rules->inviteBlocks() as $block) {
            if ($block->end <= now()->timestamp) {
                $this->rules->removeInvite($block, 'expired');
            } elseif (!Detector::eligible($block->ip, $local)) {
                $this->rules->removeInvite($block, 'exempt');
            } else {
                $active[$block->ip] = $block;
            }
        }

        $this->blocked = $active;
        // New registrations, ACL changes and web sign-ins can exempt a previously blocked IP.
        $trusted = $this->trust->trustedPeers(array_keys($active), includeCalls: false);
        foreach (array_intersect_key($active, $trusted) as $ip => $block) {
            $this->rules->removeInvite($block, 'exempt');
            unset($this->blocked[$ip]);
        }
    }

    /** Share snapshots across a batch and report decisions skipped due to capacity or age. */
    public function enforce(array $batch, array $local): int
    {
        $batch = array_diff_key($batch, $this->blocked);
        if (!$batch || count($this->blocked) >= self::MAX_BLOCKS) {
            return count($batch);
        }

        $skipped = max(0, count($batch) - self::BATCH);
        $batch = array_slice($batch, 0, self::BATCH, true);
        $local += Profiles::localAddresses();
        $trusted = $this->trust->trustedPeers(array_keys($batch), includeCalls: true);
        foreach ($batch as $ip => $match) {
            if (isset($trusted[$ip]) || !Detector::eligible($ip, $local)) {
                continue;
            }
            if (count($this->blocked) >= self::MAX_BLOCKS) {
                $skipped++;
                continue;
            }
            $profile = $match['profile'];
            $key = self::cacheKey("starts:$profile:$ip");
            $history = Cache::get($key, []);
            $now = now()->timestamp;
            if ($match['time'] < $now - 30 || $match['time'] > $now + 2) {
                $skipped++;
                continue;
            }
            $starts = array_filter($history, fn ($t) => $t > $now - 86400 && $t <= $now);
            $duration = count($starts) >= 2 ? 86400 : 3600;
            $block = new Block((string) Str::uuid(), $ip, $profile, $now, $now + $duration);
            $this->rules->blockInvite($block);
            $this->blocked[$ip] = $block;
            $starts[] = $now;
            Cache::put($key, array_slice($starts, -2), 86400);
        }

        return $skipped;
    }
}
