<?php

namespace App\Services;

use App\Models\Domain;
use App\Models\VoicemailGreetings;
use App\Models\Voicemails;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

class VoicemailGreetingService
{
    public function __construct(private AudioUploadConverter $converter) {}

    /** Voicemail IDs repeat between domains, so greetings are always matched on both. */
    private function query(Voicemails $voicemail): Builder
    {
        return VoicemailGreetings::query()
            ->where('domain_uuid', $voicemail->domain_uuid)
            ->where('voicemail_id', $voicemail->voicemail_id);
    }

    public function list(Voicemails $voicemail, int $limit, ?string $startingAfter = null): Collection
    {
        return $this->query($voicemail)
            ->when($startingAfter, fn ($query) => $query->where('voicemail_greeting_uuid', '>', $startingAfter))
            ->orderBy('voicemail_greeting_uuid')
            ->limit($limit)
            ->get();
    }

    public function find(Voicemails $voicemail, string $greetingUuid): ?VoicemailGreetings
    {
        return $this->query($voicemail)->whereKey($greetingUuid)->first();
    }

    public function create(
        Voicemails $voicemail,
        Domain $domain,
        string $name,
        ?string $description,
        UploadedFile $audio,
        ?string $userUuid = null
    ): VoicemailGreetings {
        $disk = Storage::disk('voicemail');
        $directory = $domain->domain_name.'/'.$voicemail->voicemail_id;
        $uploadPath = $directory.'/.upload_'.Str::random(40).'.wav';
        $storedPath = null;

        // Convert before taking the lock, because a large file can take a while.
        $this->converter->convert($audio, $disk->path($uploadPath));

        try {
            return DB::transaction(function () use ($voicemail, $name, $description, $userUuid, $disk, $directory, $uploadPath, &$storedPath) {
                Voicemails::query()->whereKey($voicemail->voicemail_uuid)->lockForUpdate()->firstOrFail();

                $greetingId = $this->nextGreetingId($voicemail, $directory);
                $filename = "greeting_{$greetingId}.wav";
                $storedPath = $directory.'/'.$filename;

                if (! $disk->move($uploadPath, $storedPath)) {
                    throw new RuntimeException(__('The recording could not be updated.'));
                }

                $greeting = new VoicemailGreetings();
                $greeting->voicemail_greeting_uuid = (string) Str::uuid();
                $greeting->domain_uuid = $voicemail->domain_uuid;
                $greeting->voicemail_id = $voicemail->voicemail_id;
                $greeting->greeting_id = $greetingId;
                $greeting->greeting_name = $name;
                $greeting->greeting_description = $description;
                $greeting->greeting_filename = $filename;
                $greeting->insert_date = now();
                $greeting->insert_user = $userUuid;
                $greeting->save();

                return $greeting;
            });
        } catch (Throwable $e) {
            $disk->delete(array_filter([$uploadPath, $storedPath]));
            throw $e;
        }
    }

    public function update(VoicemailGreetings $greeting, array $attributes, ?string $userUuid = null): VoicemailGreetings
    {
        $greeting->fill($attributes);

        if ($greeting->isDirty()) {
            $greeting->update_date = now();
            $greeting->update_user = $userUuid;
            $greeting->save();
        }

        return $greeting;
    }

    public function delete(Voicemails $voicemail, VoicemailGreetings $greeting, Domain $domain): void
    {
        DB::transaction(function () use ($voicemail, $greeting) {
            $locked = Voicemails::query()->whereKey($voicemail->voicemail_uuid)->lockForUpdate()->firstOrFail();
            $greeting->delete();

            if ($this->isActive($locked, $greeting)) {
                // -1 is the system default greeting.
                $locked->greeting_id = '-1';
                $locked->save();
            }
        });

        $path = $domain->domain_name.'/'.$voicemail->voicemail_id.'/'.basename((string) $greeting->greeting_filename);
        if ((string) $greeting->greeting_filename !== '' && Storage::disk('voicemail')->fileExists($path)) {
            Storage::disk('voicemail')->delete($path);
        }
    }

    public function isActive(Voicemails $voicemail, VoicemailGreetings $greeting): bool
    {
        return (string) $voicemail->greeting_id === (string) $greeting->greeting_id;
    }

    private function nextGreetingId(Voicemails $voicemail, string $directory): int
    {
        $used = $this->query($voicemail)->pluck('greeting_id')->map(fn ($id) => (int) $id)->all();
        $id = 1;

        // Also skip a file without a row, so an upload never replaces audio it does not own.
        while (in_array($id, $used, true) || Storage::disk('voicemail')->exists("{$directory}/greeting_{$id}.wav")) {
            $id++;
        }

        return $id;
    }
}
