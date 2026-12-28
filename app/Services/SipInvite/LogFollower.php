<?php

namespace App\Services\SipInvite;

use RuntimeException;

final class LogFollower
{
    private $stream;
    private int $inode;
    private string $partial = '';
    private ?int $missingSince = null;

    public function __construct(private string $path)
    {
        $this->open(true);
    }

    private function open(bool $tail): void
    {
        $file = @fopen($this->path, 'rb');
        if (!$file || ($tail && fseek($file, 0, SEEK_END) !== 0)) {
            throw new RuntimeException('Cannot open the FreeSWITCH log for SIP INVITE protection.');
        }
        $this->stream = $file;
        $this->inode = fstat($file)['ino'];
        $this->partial = '';
    }

    /** Drain the old inode before following a rename. Bound each pass so timers still run. */
    public function pump(callable $consume): bool
    {
        for ($i = 0; $i < 8; $i++) {
            $chunk = fread($this->stream, 65536);
            if ($chunk === false) {
                throw new RuntimeException('FreeSWITCH log read failed.');
            }
            if ($chunk === '') {
                clearstatcache(true, $this->path);
                $stat = @stat($this->path);
                if (!$stat) {
                    // Rotation can briefly leave no file at the original path.
                    $this->missingSince ??= time();
                    if (time() - $this->missingSince < 5) {
                        fseek($this->stream, 0, SEEK_CUR);
                        return false;
                    }
                    throw new RuntimeException('FreeSWITCH log missing.');
                }
                $this->missingSince = null;
                if ($stat['ino'] !== $this->inode || $stat['size'] < ftell($this->stream)) {
                    $this->open(false);
                    continue;
                }
                fseek($this->stream, 0, SEEK_CUR);
                return false;
            }

            $lines = explode("\n", $this->partial.$chunk);
            $this->partial = substr(array_pop($lines), 0, 8193);
            foreach ($lines as $line) {
                $consume($line);
            }
        }
        return true;
    }
}
