<?php

namespace App\Services\SipInvite;

use Illuminate\Support\Str;
use InvalidArgumentException;

/** A complete rule identity survives a worker or cache restart in the kernel comment. */
final readonly class Block
{
    public const CHAIN = 'sip-invite';

    public function __construct(
        public string $id,
        public string $ip,
        public string $profile,
        public int $start,
        public int $end,
    ) {
        if (!Str::isUuid($id) || !filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)
            || !preg_match('/^'.Profiles::NAME.'$/D', $profile) || $start >= $end) {
            throw new InvalidArgumentException('Invalid SIP INVITE block.');
        }
    }

    public function arguments(): array
    {
        // xt_time uses UTC and includes the last second. Our interval is [start,end).
        return ['-s', $this->ip, '-m', 'time', '--datestop', gmdate('Y-m-d\TH:i:s', $this->end - 1),
            '-m', 'comment', '--comment', "fspbx-invite:$this->id:$this->start:$this->end:$this->profile", '-j', 'DROP'];
    }

    /** Parse only our tagged DROP rows from iptables -L -n --line-numbers. */
    public static function parse(string $line): ?self
    {
        if (!preg_match('~^\s*\d+\s+DROP\s+\S+\s+--\s+([\d.]+)\s+0\.0\.0\.0/0\s+.*'
            .'/\* fspbx-invite:([a-f0-9-]{36}):(\d{10}):(\d{10}):('.Profiles::NAME.') \*/\s*$~D', $line, $m)
            || !Str::isUuid($m[2]) || !filter_var($m[1], FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) || $m[3] >= $m[4]) {
            return null;
        }

        return new self($m[2], $m[1], $m[5], (int) $m[3], (int) $m[4]);
    }
}
