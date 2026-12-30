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
        $socket = retry(60, fn () => $listener->connection(), 1000);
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

        // HEARTBEAT wakes the worker check on quiet systems. The bundled PHP ESL
        // can invalidate the socket on a timed read while connected() stays true.
        $nextCheck = 0;
        try {
            while ($socket->connected() && $socket->socketDescriptor() >= 0) {
                $now = now()->timestamp;
                if ($now >= $nextCheck) {
                    try {
                        $nextCheck = $this->checkInviteWorker($now);
                    } catch (Throwable $e) {
                        report($e);
                        $this->inviteWorker = null;
                        $nextCheck = $now + 30;
                    }
                }
                $event = $socket->recvEvent();
                if (!$event) {
                    break;
                }
                if ($event->getHeader('Event-Name') === 'HEARTBEAT') {
                    continue;
                }
                try {
                    $firewall->handle($event);
                } catch (Throwable $e) {
                    report($e);
                }
            }
        } finally {
            $this->inviteWorker?->stop(2);
        }
        $this->warn('FreeSWITCH event socket disconnected.');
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
