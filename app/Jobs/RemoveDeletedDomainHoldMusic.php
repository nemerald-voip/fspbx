<?php

namespace App\Jobs;

use App\Models\Domain;
use App\Services\MusicOnHoldService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\File;
use RuntimeException;

class RemoveDeletedDomainHoldMusic implements ShouldQueue
{
    use Queueable;

    public int $tries = 8;
    public int $backoff = 30;

    public function __construct(private string $domainName, private array $families) {}

    public function runAfterCommit(): void
    {
        try {
            Bus::dispatchNow($this);
        } catch (\Throwable $error) {
            report($error);
            if (config('queue.connections.'.config('queue.default').'.driver') !== 'sync') {
                rescue(fn () => Bus::dispatch($this->delay(15)));
            }
        }
    }

    public function handle(MusicOnHoldService $music): void
    {
        // A delayed retry may encounter a new account with the same directory name.
        if ($this->domainName !== 'global' && ! Domain::where('domain_name', $this->domainName)->exists()) {
            $root = realpath(rtrim(config('filesystems.disks.sounds.root'), '/').'/music');
            $account = $root.'/'.$this->domainName;
            if ($root !== false && realpath($account) === $account) {
                foreach ($this->families as $family) {
                    if ($music->streamPathIsInUse($this->domainName, $family)) {
                        continue;
                    }
                    $path = $account.'/'.$family;
                    if (is_link($path)) {
                        if (! File::delete($path)) {
                            throw new RuntimeException('Could not remove hold music link '.$path);
                        }
                    } elseif (realpath($path) === $path && is_dir($path)) {
                        File::deleteDirectory($path);
                        if (is_dir($path)) {
                            throw new RuntimeException('Could not remove hold music directory '.$path);
                        }
                    }
                }
                if (scandir($account) === ['.', '..']) {
                    rmdir($account);
                }
            }
        }
        $result = $music->reloadLocalStream();
        if (! $result['success']) {
            throw new RuntimeException('Failed to reload hold music: '.$result['message']);
        }
    }
}
