<?php

namespace App\Services;

use App\Models\Domain;
use App\Models\Recordings;
use App\Models\VoicemailGreetings;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;

/**
 * Builds short-lived signed links for stored recordings and voicemail greetings, and finds
 * the file behind one. The file always comes from the database row, never from the request.
 */
class AudioLinkService
{
    private const EXTENSIONS = ['wav', 'mp3', 'm4a', 'ogg'];

    public function recordingPath(Recordings $recording, Domain $domain): ?string
    {
        return $this->path('recordings', [$domain->domain_name, $recording->recording_filename]);
    }

    public function greetingPath(VoicemailGreetings $greeting, Domain $domain): ?string
    {
        return $this->path('voicemail', [$domain->domain_name, $greeting->voicemail_id, $greeting->greeting_filename]);
    }

    /** @return array{audio_url:string, download_url:?string, expires_at:int} */
    public function links(string $route, string $uuid, bool $allowDownload = true, int $ttlSeconds = 600): array
    {
        $expiresAt = Carbon::now()->addSeconds($ttlSeconds);

        return [
            'audio_url' => URL::temporarySignedRoute($route.'.stream', $expiresAt, ['uuid' => $uuid]),
            'download_url' => $allowDownload
                ? URL::temporarySignedRoute($route.'.download', $expiresAt, ['uuid' => $uuid])
                : null,
            'expires_at' => $expiresAt->timestamp,
        ];
    }

    private function path(string $disk, array $segments): ?string
    {
        foreach ($segments as $segment) {
            // Each stored value must be a single path segment, so a bad row cannot leave its directory.
            if (in_array((string) $segment, ['', '.', '..'], true) || strpbrk((string) $segment, "/\\\0") !== false) {
                return null;
            }
        }

        $relativePath = implode('/', $segments);
        if (! in_array(strtolower(pathinfo($relativePath, PATHINFO_EXTENSION)), self::EXTENSIONS, true)) {
            return null;
        }

        $absolutePath = Storage::disk($disk)->path($relativePath);

        return is_file($absolutePath) ? $absolutePath : null;
    }
}
