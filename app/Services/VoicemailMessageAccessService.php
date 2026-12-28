<?php

namespace App\Services;

use App\Models\VoicemailMessages;
use App\Models\Voicemails;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

/** Mailbox access for the signed-in user. Emailed download links use their own signature. */
class VoicemailMessageAccessService
{
    public function mailboxes(): Builder
    {
        $domain = session('domain_uuid');
        abort_unless(userCheckPermission('voicemail_message_view') && is_string($domain) && Str::isUuid($domain), 403);

        $mailboxes = Voicemails::where('domain_uuid', $domain);
        if (! userCheckPermission('voicemail_view')) {
            // Match the dashboard's My VMs mailbox, including its account.
            $extension = auth()->user()?->extension()->where('domain_uuid', $domain)->toBase()->value('extension');
            abort_unless(filled($extension), 403);
            $mailboxes->where('voicemail_id', $extension);
        }

        return $mailboxes;
    }

    public function messages(): Builder
    {
        $mailboxes = $this->mailboxes();

        return VoicemailMessages::where('domain_uuid', session('domain_uuid'))
            ->whereIn('voicemail_uuid', $mailboxes->select('voicemail_uuid'));
    }

    public function message(mixed $uuid): VoicemailMessages
    {
        $messages = $this->messages();
        abort_unless(is_string($uuid) && Str::isUuid($uuid), 404);

        return $messages->findOrFail($uuid);
    }
}
