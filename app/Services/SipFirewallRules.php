<?php

namespace App\Services;

use App\Services\SipInvite\Block;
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
        $this->insert($chain, ['-s', $ip, '-j', 'DROP'], $log);
    }

    public function prepareInvites(): void
    {
        if (!$this->exists(['-S', Block::CHAIN])) {
            $this->command(['-N', Block::CHAIN])->mustRun();
        }
        if (!$this->exists(['-C', 'INPUT', '-j', Block::CHAIN])) {
            $this->command(['-I', 'INPUT', '-j', Block::CHAIN])->mustRun();
        }
    }

    /** @return array<string, Block> Indexed by immutable action ID, never by line number. */
    public function inviteBlocks(): array
    {
        $output = $this->command(['-L', Block::CHAIN, '-n', '--line-numbers'])->mustRun()->getOutput();
        $blocks = [];
        foreach (explode("\n", $output) as $line) {
            if ($block = Block::parse($line)) {
                $blocks[$block->id] = $block;
            }
        }

        return $blocks;
    }

    public function blockInvite(Block $block): void
    {
        $this->insert(Block::CHAIN, $block->arguments(), [
            'event_guard_log_uuid' => $block->id,
            'hostname' => gethostname(),
            'log_date' => now(),
            'filter' => Block::CHAIN,
            'ip_address' => $block->ip,
            'log_status' => 'blocked',
        ]);
    }

    public function removeInvite(Block $block, string $reason): void
    {
        $check = ['-C', Block::CHAIN, ...$block->arguments()];
        if ($this->exists($check)) {
            $this->command(['-D', Block::CHAIN, ...$block->arguments()])->mustRun();
        }
        if ($this->exists($check)) {
            throw new \RuntimeException('SIP INVITE block is still present.');
        }
        DB::table('v_event_guard_logs')->where('event_guard_log_uuid', $block->id)
            ->where('filter', Block::CHAIN)->where('log_status', 'blocked')
            ->update(['log_status' => $reason, 'update_date' => now()]);
    }

    public function disableInvites(): void
    {
        if (!$this->exists(['-S', Block::CHAIN])) {
            return;
        }
        foreach ($this->inviteBlocks() as $block) {
            $this->removeInvite($block, 'disabled');
        }
        if ($this->inviteBlocks()) {
            throw new \RuntimeException('Some SIP INVITE blocks could not be released.');
        }
    }

    private function insert(string $chain, array $rule, array $log): void
    {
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

    protected function command(array $arguments): Process
    {
        return new Process(['sudo', '-n', '/sbin/iptables', '-w', '5', ...$arguments], timeout: 10);
    }
}
