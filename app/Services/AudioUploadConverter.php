<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Process;
use RuntimeException;

class AudioUploadConverter
{
    /**
     * Convert an upload to mono, 16 kHz, 16-bit PCM WAV and move it into place atomically.
     *
     * @return array{bytes:int, sha256:string}
     */
    public function convert(UploadedFile $upload, string $targetPath): array
    {
        $directory = dirname($targetPath);

        if (! is_dir($directory) && ! mkdir($directory, 0775, true) && ! is_dir($directory)) {
            throw new RuntimeException(__('Unable to create the recording directory.'));
        }

        $temporaryPath = $directory.'/.'.basename($targetPath).'.'.bin2hex(random_bytes(8)).'.tmp.wav';

        try {
            $result = Process::timeout(120)->run([
                'ffmpeg', '-nostdin', '-hide_banner', '-loglevel', 'error', '-y',
                '-i', $upload->getRealPath(), '-vn', '-acodec', 'pcm_s16le',
                '-ac', '1', '-ar', '16000', $temporaryPath,
            ]);

            if (! $result->successful() || ! is_file($temporaryPath) || filesize($temporaryPath) === 0) {
                throw new RuntimeException(__('The uploaded audio could not be converted to a valid recording.'));
            }

            if (! rename($temporaryPath, $targetPath)) {
                throw new RuntimeException(__('The recording could not be updated.'));
            }

            clearstatcache(true, $targetPath);

            return [
                'bytes' => (int) filesize($targetPath),
                'sha256' => (string) hash_file('sha256', $targetPath),
            ];
        } finally {
            if (is_file($temporaryPath)) {
                @unlink($temporaryPath);
            }
        }
    }
}
