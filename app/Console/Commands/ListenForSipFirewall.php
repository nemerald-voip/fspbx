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
    protected $description = 'Protect the PBX from failed SIP authentication and abandoned INVITEs';

    private ?Process $inviteWorker = null;

    public function handle(FreeswitchEslService $listener, SipFirewall $firewall): int
    {
        // On a cold start systemd can report FreeSWITCH active before its socket accepts connections.
        retry(60, fn () => $listener->connection(), 1000);
        // Use a dedicated subscription. The policy reads live registrations on its own connection.
        if (!$listener->subscribeToEvents('plain', SipFirewall::EVENTS)) {
            return self::FAILURE;
        }
        DB::table('v_event_guard_logs')->limit(1)->value('event_guard_log_uuid');
        $firewall->initialize();
        if (getenv('NOTIFY_SOCKET')) {
            (new Process(['systemd-notify', '--ready']))->mustRun();
        }
        $this->info('FS PBX SIP Firewall is listening for SIP registrations and authentication failures.');

        // A blocking recvEvent() would leave a failed child unnoticed on a quiet PBX.
        // Use the subscribed socket directly so a disconnect always re-runs initialization.
        $socket = $listener->connection();
        $nextCheck = 0;
        try {
            while ($socket->connected()) {
                $now = time();
                if ($now >= $nextCheck) {
                    try {
                        $nextCheck = $this->checkInviteWorker($now);
                    } catch (Throwable $e) {
                        report($e);
                        $this->inviteWorker = null;
                        $nextCheck = $now + 30;
                    }
                }
                if ($event = $socket->recvEventTimed(500)) {
                    try {
                        $firewall->handle($event);
                    } catch (Throwable $e) {
                        report($e);
                    }
                }
            }
        } finally {
            $this->inviteWorker?->stop(2);
        }
        return self::FAILURE; // systemd reconnects and resubscribes after a socket disconnect.
    }

    private function checkInviteWorker(int $now): int
    {
        $worker = $this->inviteWorker;
        if (!$worker) {
            $this->inviteWorker = new Process([
                '/usr/bin/nice', '-n', '10', PHP_BINARY, '-d', 'memory_limit=128M',
                base_path('artisan'), 'sip-firewall:process-invites', (string) getmypid(),
            ], base_path(), ['NOTIFY_SOCKET' => false], timeout: null);
            $this->inviteWorker->start();
        } elseif (!$worker->isRunning()) {
            $this->inviteWorker = null;
            logger()->warning('SIP INVITE worker exited. Retrying in 30 seconds.', ['exit' => $worker->getExitCode()]);

            return $now + 30;
        } else {
            $worker->clearOutput()->clearErrorOutput();
            if ($now - $worker->getLastOutputTime() > 90) {
                $worker->signal(SIGKILL);
            }
        }

        return $now + 5;
    }
}
