<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Exception\ProcessFailedException;
use Symfony\Component\Process\Process;

class SipFirewallRules
{
    public function prepare(): void
    {
        foreach (['sip-auth-fail', 'sip-auth-ip'] as $chain) {
            if (!$this->exists(['-S', $chain])) {
                $this->command(['-N', $chain])->mustRun();
            }
            if (!$this->exists(['-C', 'INPUT', '-j', $chain])) {
                $this->command(['-I', 'INPUT', '-j', $chain])->mustRun();
            }
        }
    }

    public function block(string $ip, string $chain, array $log): void
    {
        $rule = ['-s', $ip, '-j', 'DROP'];
        if ($this->exists(['-C', $chain, ...$rule])) {
            return;
        }

        $inserted = false;
        try {
            DB::transaction(function () use ($chain, $rule, $log, &$inserted) {
                DB::table('v_event_guard_logs')->insert($log);
                $this->command(['-I', $chain, ...$rule])->mustRun();
                $inserted = true;
            });
        } catch (\Throwable $e) {
            if ($inserted) {
                $this->command(['-D', $chain, ...$rule])->mustRun();
            }
            throw $e;
        }
    }

    private function exists(array $arguments): bool
    {
        $process = $this->command($arguments);
        $status = $process->run();
        if ($status !== 0 && $status !== 1) {
            throw new ProcessFailedException($process);
        }
        return $status === 0;
    }

    private function command(array $arguments): Process
    {
        return new Process(['sudo', '-n', '/sbin/iptables', '-w', '5', ...$arguments], timeout: 10);
    }
}
