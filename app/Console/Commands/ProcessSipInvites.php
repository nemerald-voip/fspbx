<?php

namespace App\Console\Commands;

use App\Models\DefaultSettings;
use App\Services\AccessControlService;
use App\Services\FreeswitchEslService;
use App\Services\SipFirewallRules;
use App\Services\SipFirewallTrust;
use App\Services\SipInvite\Detector;
use App\Services\SipInvite\Enforcer;
use App\Services\SipInvite\LogFollower;
use App\Services\SipInvite\Profiles;
use App\Services\SipInvite\Settings;
use DateTimeZone;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Throwable;

/** Internal child of the local SIP Firewall. No scheduler or queue dependency. */
class ProcessSipInvites extends Command
{
    private const SETTINGS_INTERVAL = 10;

    protected $signature = 'sip-firewall:process-invites {parent}';
    protected $hidden = true;

    public function handle(SipFirewallRules $rules, Settings $settings): int
    {
        $parent = (int) $this->argument('parent');
        if ($parent < 2 || $parent !== posix_getppid()) {
            return self::FAILURE;
        }
        $lock = fopen(storage_path('framework/sip-invite.lock'), 'c');
        if (!$lock || !flock($lock, LOCK_EX | LOCK_NB)) {
            return self::FAILURE;
        }

        $stop = false;
        pcntl_async_signals(true);
        pcntl_signal(SIGTERM, static function () use (&$stop) { $stop = true; });

        // Stay responsive to settings changes without blocking the REGISTER listener.
        $paused = false;
        while (!$stop && posix_getppid() === $parent) {
            fwrite(STDOUT, ".\n");
            if (!$settings->enabled()) {
                if (!$paused) {
                    $rules->disableInvites();
                    Cache::forget(Enforcer::cacheKey('strikes'));
                    $paused = true;
                }
                sleep(self::SETTINGS_INTERVAL);
                continue;
            }

            $paused = false;
            $this->monitor($rules, $settings, $parent, $stop);
        }

        return self::SUCCESS;
    }

    private function monitor(SipFirewallRules $rules, Settings $settings, int $parent, bool &$stop): void
    {
        // Open at the end of the current log each time protection is enabled.
        $checkpoint = Enforcer::cacheKey('strikes');
        $switch = app(FreeswitchEslService::class);
        $guard = new Enforcer(new SipFirewallTrust($switch, app(AccessControlService::class)), $rules);
        $directory = DefaultSettings::where('default_setting_category', 'switch')
            ->where('default_setting_subcategory', 'log')->where('default_setting_name', 'dir')
            ->where('default_setting_enabled', 'true')->value('default_setting_value');
        $file = rtrim(trim((string) $directory) ?: '/var/log/freeswitch', '/').'/freeswitch.log';
        $zonefile = (string) realpath('/etc/localtime');
        $zone = new DateTimeZone(str_contains($zonefile, '/zoneinfo/')
            ? explode('/zoneinfo/', $zonefile, 2)[1]
            : trim((string) file_get_contents('/etc/timezone')));
        $log = new LogFollower($file);
        $rules->prepareInvites();

        $detector = null;
        $batch = [];
        $refresh = $maintenance = $save = $check = $report = 0;
        $heartbeat = time() + self::SETTINGS_INTERVAL;
        $discarded = 0;

        while (!$stop && posix_getppid() === $parent) {
            $now = time();
            if ($now >= $heartbeat) {
                // The parent watches for a stuck ESL or database read.
                fwrite(STDOUT, ".\n");
                if (!$settings->enabled()) {
                    return;
                }
                $heartbeat = $now + self::SETTINGS_INTERVAL;
            }
            if ($now >= $refresh || !$switch->isConnected()) {
                if (!$switch->isConnected()) {
                    $switch->reconnect();
                }
                [$profiles, $local, $incomplete] = Profiles::discover($switch);
                $strikes = $detector?->checkpoint() ?? Cache::pull($checkpoint, []);
                $detector = new Detector($zone, $profiles, $local);
                $detector->restore($strikes, $now);
                $detector->dirty = true;
                if ($incomplete) {
                    logger()->warning('SIP INVITE protection skipped an unverified profile. Retrying discovery in five minutes.');
                }
                $refresh = $now + ($incomplete ? 300 : 86400);
                $maintenance = 0;
                $batch = [];
            }
            if ($now >= $maintenance) {
                $guard->reconcile($local + Profiles::localAddresses());
                $detector->setBlocked($guard->blockedIps());
                $maintenance = $now + 30;
            }

            $detector->purge($now);
            $busy = $log->pump(static function ($line) use ($detector, $now, &$batch, &$discarded) {
                if ($match = $detector->read($line, $now)) {
                    if (count($batch) < Enforcer::BATCH) {
                        $batch[$match['ip']] ??= $match;
                    } else {
                        $discarded++;
                    }
                }
            });

            if ($batch && $now >= $check) {
                $check = $now + 2;
                try {
                    $discarded += $guard->enforce($batch, $local);
                } catch (Throwable $e) {
                    // Never retry the old decision after an incomplete safety check.
                    $check = $now + 30;
                    logger()->warning('SIP INVITE decision skipped', ['exception' => $e::class]);
                }
                $batch = [];
                $detector->setBlocked($guard->blockedIps());
            }
            if ($now >= $save && $detector->dirty) {
                Cache::put($checkpoint, $detector->checkpoint(), 600);
                $detector->dirty = false;
                $save = $now + 5;
            }
            if ($now >= $report) {
                if ($discarded || $detector->skipped) {
                    logger()->warning('SIP INVITE protection skipped records', [
                        'records' => $detector->skipped, 'decisions' => $discarded,
                    ]);
                    $discarded = $detector->skipped = 0;
                }
                $report = $now + 60;
            }
            usleep($busy ? 10000 : 250000);
        }
        if ($detector?->dirty) {
            Cache::put($checkpoint, $detector->checkpoint(), 600);
        }
    }
}
