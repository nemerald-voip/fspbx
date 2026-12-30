<?php

namespace App\Http\Controllers;

use App\Models\Domain;
use App\Models\Recordings;
use App\Models\VoicemailGreetings;
use App\Services\AudioLinkService;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Serves the signed audio links issued by the v1 API. The signature is the authorization:
 * the API checked the caller's domain access and permission before issuing the link.
 */
class AudioLinkController extends Controller
{
    public function __construct(private AudioLinkService $links) {}

    public function streamRecording(string $uuid): BinaryFileResponse
    {
        return $this->respond($this->recordingPath($uuid), false);
    }

    public function downloadRecording(string $uuid): BinaryFileResponse
    {
        return $this->respond($this->recordingPath($uuid), true);
    }

    public function streamGreeting(string $uuid): BinaryFileResponse
    {
        return $this->respond($this->greetingPath($uuid), false);
    }

    public function downloadGreeting(string $uuid): BinaryFileResponse
    {
        return $this->respond($this->greetingPath($uuid), true);
    }

    private function recordingPath(string $uuid): ?string
    {
        abort_unless(Str::isUuid($uuid), 404);
        $recording = Recordings::query()->whereKey($uuid)->firstOrFail();

        return $this->links->recordingPath($recording, Domain::query()->whereKey($recording->domain_uuid)->firstOrFail());
    }

    private function greetingPath(string $uuid): ?string
    {
        abort_unless(Str::isUuid($uuid), 404);
        $greeting = VoicemailGreetings::query()->whereKey($uuid)->firstOrFail();

        return $this->links->greetingPath($greeting, Domain::query()->whereKey($greeting->domain_uuid)->firstOrFail());
    }

    private function respond(?string $path, bool $download): BinaryFileResponse
    {
        abort_if($path === null, 404);

        $headers = [
            'Content-Type' => match (strtolower(pathinfo($path, PATHINFO_EXTENSION))) {
                'mp3' => 'audio/mpeg',
                'm4a' => 'audio/mp4',
                'ogg' => 'audio/ogg',
                default => 'audio/wav',
            },
            'Cache-Control' => 'no-store',
            'X-Content-Type-Options' => 'nosniff',
        ];

        // BinaryFileResponse answers HTTP Range requests, which browsers need for seeking.
        $response = $download
            ? response()->download($path, basename($path), $headers)
            : response()->file($path, $headers);

        // It also marks itself public, whatever the header above says.
        return $response->setPrivate();
    }
}
