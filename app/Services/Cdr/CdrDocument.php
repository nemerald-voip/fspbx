<?php

namespace App\Services\Cdr;

use App\Support\CdrPickupHistory;
use App\Support\CdrVoicemailHandoff;
use Illuminate\Support\Str;
use SimpleXMLElement;
use UnexpectedValueException;

final class CdrDocument
{
    public readonly SimpleXMLElement $xml;
    public readonly string $source;
    public readonly string $uuid;
    public readonly array $details;
    public readonly array $profiles;
    public readonly array $pickup;

    public function __construct(string $source)
    {
        $source = ltrim($source);
        if (str_starts_with(strtolower($source), '%3c')) {
            $source = urldecode($source);
        }
        if (str_contains($source, "\0") || stripos($source, '<!DOCTYPE') !== false) {
            throw new UnexpectedValueException('Unexpected document type in CDR XML');
        }
        $xml = simplexml_load_string($source, SimpleXMLElement::class, LIBXML_NONET | LIBXML_NOCDATA | LIBXML_NOERROR | LIBXML_NOWARNING);
        if ($xml === false) {
            $source = preg_replace('~</?[0-9]+>~', '', $source);
            // Older switches can write literal angle brackets inside SIP address headers.
            $source = preg_replace_callback('~<(sip_full_\w+)>([^\r\n]*?)</\1>~',
                static fn ($m) => '<'.$m[1].'>'.htmlspecialchars($m[2], ENT_XML1, 'UTF-8', false).'</'.$m[1].'>', $source);
            $xml = simplexml_load_string($source, SimpleXMLElement::class, LIBXML_NONET | LIBXML_NOCDATA | LIBXML_NOERROR | LIBXML_NOWARNING);
        }
        if ($xml === false || $xml->getName() !== 'cdr' || !Str::isUuid((string) $xml->variables->uuid)) {
            throw new UnexpectedValueException('Invalid CDR XML or call UUID');
        }
        $this->source = $source;
        $this->xml = $xml;
        $this->uuid = strtolower((string) $xml->variables->uuid);
        $this->details = json_decode(json_encode($xml, JSON_THROW_ON_ERROR), true, flags: JSON_THROW_ON_ERROR);
        $flow = $this->details['callflow'] ?? [];
        if (!is_array($flow)) {
            throw new UnexpectedValueException('Invalid CDR callflow');
        }
        $this->profiles = array_is_list($flow) ? $flow : [$flow];
        foreach ($this->profiles as $profile) {
            if (!is_array($profile) || !is_array($profile['times'] ?? [])) {
                throw new UnexpectedValueException('Invalid CDR caller profile');
            }
        }
        $this->pickup = CdrPickupHistory::events($this->details['variables'], $this->profiles);
    }

    public function variable(string $name): string
    {
        return rawurldecode((string) $this->xml->variables->{$name});
    }

    public static function callFlow(array $details): ?array
    {
        if (empty($details['callflow'])) {
            return null;
        }
        $profiles = $details['callflow'];
        $profiles = array_reverse(array_is_list($profiles) ? $profiles : [$profiles]);
        foreach ($profiles as $i => $profile) {
            $end = $profiles[$i + 1]['times']['profile_created_time'] ?? $details['variables']['end_uepoch'] ?? '';
            $start = $profile['times']['profile_created_time'] ?? 0;
            $profiles[$i]['times']['profile_end_time'] = $end;
            if ($end > 0 || $start > 0) {
                $duration = (int) round(((int) $end - (int) $start) / 1000000);
                $profiles[$i]['times']['profile_duration_seconds'] = $duration;
                $profiles[$i]['times']['profile_duration_formatted'] = gmdate('G:i:s', $duration);
            }
        }
        $pickup = CdrPickupHistory::events($details['variables'] ?? [], $profiles);
        if ($pickup) {
            $profiles[0]['pickup_events'] = $pickup;
        }
        $voicemail = CdrVoicemailHandoff::fromDetails($details);
        if ($voicemail !== null) {
            $profiles[0]['voicemail_handoff'] = $voicemail;
        }
        return $profiles;
    }
}
