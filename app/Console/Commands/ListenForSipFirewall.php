<?php

namespace App\Console\Commands;

use App\Services\FreeswitchEslService;
use App\Services\SipFirewall;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;
use Throwable;

class ListenForSipFirewall extends Command
{
    protected $signature = 'esl:listen-sip-firewall';
    protected $description = 'Protect the PBX from repeated failed SIP registrations';

    public function handle(FreeswitchEslService $listener, SipFirewall $firewall): int
    {
        // On a cold start systemd can report FreeSWITCH active before its socket accepts connections.
        retry(60, fn () => $listener->connection(), 1000);
        // Use a dedicated subscription. The policy reads live registrations on its own connection.
        // Positive socket filters are ORed. Only successes lack registration-type.
        if (!$listener->subscribeToEvents('plain', SipFirewall::EVENTS, [
            'Event-Subclass' => 'sofia::register',
            'registration-type' => 'REGISTER',
        ])) {
            return self::FAILURE;
        }
        DB::table('v_event_guard_logs')->limit(1)->value('event_guard_log_uuid');
        $firewall->initialize();
        if (getenv('NOTIFY_SOCKET')) {
            (new Process(['systemd-notify', '--ready']))->mustRun();
        }
        $this->info('FS PBX SIP Firewall is listening for SIP registration results.');

        $listener->listen(function ($event) use ($firewall) {
            try {
                $firewall->handle($event);
            } catch (Throwable $e) {
                report($e);
            }
        });
        return self::FAILURE; // systemd reconnects and resubscribes after a socket disconnect.
    }
}
