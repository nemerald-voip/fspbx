<?php

namespace App\Support;

class CdrVoicemailHandoff
{
    /** Final mailbox variables can identify a single executed voicemail visit on this channel. */
    public static function fromDetails(array $details): ?array
    {
        $vars = $details['variables'] ?? [];
        $mailbox = $vars['voicemail_id'] ?? null;
        if (($vars['voicemail_action'] ?? null) !== 'save' || empty($vars['voicemail_answer_stamp'])
            || !is_scalar($mailbox) || !ctype_digit((string) $mailbox)) {
            return null;
        }

        $apps = $details['app_log']['application'] ?? [];
        if (isset($apps['@attributes'])) {
            $apps = [$apps];
        }
        $event = null;
        $bridge = null;
        foreach (is_array($apps) ? $apps : [] as $app) {
            $attrs = $app['@attributes'] ?? [];
            $name = $attrs['app_name'] ?? '';
            $stamp = $attrs['app_stamp'] ?? null;
            if ($name === 'bridge') {
                $bridge = is_numeric($stamp) ? (int) $stamp : null;
                // The final bridge result cannot describe a bridge before this voicemail visit.
                if ($event !== null) {
                    $event['unanswered_bridge_at'] = null;
                }
            }
            $data = $attrs['app_data'] ?? null;
            if ($name !== 'lua' || !is_string($data) || urldecode($data) !== 'app.lua voicemail') {
                continue;
            }
            if ($event !== null || !is_numeric($stamp) || (int) $stamp <= 0) {
                return null;
            }
            $seconds = $vars['voicemail_message_seconds'] ?? null;
            $event = [
                'mailbox' => (string) $mailbox,
                'at' => (int) $stamp,
                'message_seconds' => is_numeric($seconds) && $seconds > 0 ? (int) $seconds : null,
                'unanswered_bridge_at' => ($vars['last_bridge_hangup_cause'] ?? '') === 'NO_ANSWER' ? $bridge : null,
            ];
        }
        return $event;
    }
}
