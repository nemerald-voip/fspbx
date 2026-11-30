<?php

namespace App\Services;

use App\Models\VoicemailMessages;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Symfony\Component\HttpFoundation\Response;

class VoicemailMessageUrlService
{
    public function downloadUrlForMessage(VoicemailMessages $message, int $ttlSeconds = 604800): ?string
    {
        if (!$this->resolveMessageFile($message)) {
            return null;
        }

        return URL::temporarySignedRoute(
            'voicemails.messages.public-download',
            now()->addSeconds($ttlSeconds),
            ['message_uuid' => $message->voicemail_message_uuid]
        );
    }

    public function audioResponse(VoicemailMessages $message, bool $download): Response
    {
        $file = $this->resolveMessageFile($message);
        abort_unless($file, 404, __('Voicemail recording not found.'));

        $disposition = $download ? 'attachment' : 'inline';
        $headers = ['Content-Type' => $file['mime'], 'Cache-Control' => 'private, no-cache'];
        if (isset($file['contents'])) {
            $headers['Content-Disposition'] = $disposition.'; filename="'.$file['filename'].'"';
            return response($file['contents'], 200, $headers);
        }

        $disk = Storage::disk('voicemail');
        if (config('filesystems.disks.voicemail.driver') === 'local') {
            return response()->download($disk->path($file['path']), $file['filename'], $headers, $disposition);
        }

        return $disk->response($file['path'], $file['filename'], $headers, $disposition);
    }

    public function resolveMessageFile(VoicemailMessages $message): ?array
    {
        $message->loadMissing([
            'domain:domain_uuid,domain_name',
            'voicemail:voicemail_uuid,domain_uuid,voicemail_id',
        ]);

        $domainName = $message->domain?->domain_name;
        $voicemailId = $message->voicemail?->voicemail_id;

        if (!$domainName || !$voicemailId || $message->voicemail->domain_uuid !== $message->domain_uuid) {
            return null;
        }

        $basePath = $domainName . '/' . $voicemailId . '/msg_' . $message->voicemail_message_uuid;
        $disk = Storage::disk('voicemail');

        foreach (['wav', 'mp3'] as $extension) {
            $path = $basePath . '.' . $extension;

            if ($disk->exists($path)) {
                return [
                    'path' => $path,
                    'filename' => 'msg_' . $message->voicemail_message_uuid . '.' . $extension,
                    'mime' => $extension === 'mp3' ? 'audio/mpeg' : 'audio/wav',
                ];
            }
        }

        // FreeSWITCH removes the filesystem copy when a mailbox uses database audio storage.
        $encoded = array_key_exists('message_base64', $message->getAttributes())
            ? $message->message_base64
            : VoicemailMessages::whereKey($message->getKey())->value('message_base64');
        $audio = base64_decode($encoded ?? '', true);
        if ($audio === false || $audio === '') {
            return null;
        }

        $wav = str_starts_with($audio, 'RIFF');
        return [
            'contents' => $audio,
            'filename' => 'msg_'.$message->getKey().($wav ? '.wav' : '.mp3'),
            'mime' => $wav ? 'audio/wav' : 'audio/mpeg',
        ];
    }
}
