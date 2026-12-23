<?php

namespace App\Services\Messaging;

use App\Models\DomainSettings;
use App\Models\Extensions;
use App\Models\SmsDestinations;
use App\Services\Messaging\Data\MessageRouteData;
use App\Services\RingotelApiService;
use libphonenumber\PhoneNumberFormat;

class MessageDestinationResolver
{
    public function isLocal(string $destination): bool
    {
        return SmsDestinations::whereIn('destination', $this->buildPhoneLookupValues($destination))
            ->where('enabled', 'true')->exists();
    }

    public function resolve(string $destination): MessageRouteData
    {
        messaging_webhook_debug('MessageDestinationResolver resolve()', [
            'destination' => $destination,
        ]);

        $lookupValues = $this->buildPhoneLookupValues($destination);

        messaging_webhook_debug('MessageDestinationResolver lookup values', [
            'lookup_values' => $lookupValues,
        ]);

        $config = SmsDestinations::whereIn('destination', $lookupValues)
            ->where('enabled', 'true')
            ->first();

        if (!$config) {
            messaging_webhook_debug('SmsDestination not found', [
                'destination' => $destination,
                'lookup_values' => $lookupValues,
            ]);

            throw new \RuntimeException('No SmsDestination found for destination: ' . $destination);
        }

        messaging_webhook_debug('SmsDestination found', [
            'matched_destination' => $config->destination,
            'domain_uuid' => $config->domain_uuid,
            'chatplan_detail_data' => $config->chatplan_detail_data,
            'email' => $config->email,
        ]);

        $extension = null;

        if (!empty($config->chatplan_detail_data)) {
            $extension = Extensions::with('mobile_app')
                ->where('domain_uuid', $config->domain_uuid)
                ->where('extension', $config->chatplan_detail_data)
                ->first();

            messaging_webhook_debug('Extension lookup complete', [
                'extension_found' => (bool) $extension,
                'extension_uuid' => $extension?->extension_uuid,
                'extension' => $extension?->extension,
                'has_mobile_app' => (bool) $extension?->mobile_app?->isRingotel(),
            ]);
        }

        $orgId = DomainSettings::where('domain_uuid', $config->domain_uuid)
            ->where('domain_setting_category', 'app shell')
            ->where('domain_setting_subcategory', RingotelApiService::ORG_ID_SETTING)
            ->value('domain_setting_value');

        messaging_webhook_debug('Org ID lookup complete', [
            'org_id' => $orgId,
        ]);

        return MessageRouteData::from([
            'domainUuid' => $config->domain_uuid,
            'destination' => $config->destination,
            'extensionUuid' => $extension?->extension_uuid,
            'extension' => $extension?->extension,
            'hasMobileApp' => (bool) $extension?->mobile_app?->isRingotel(),
            'email' => $config->email ?: null,
            'orgId' => $orgId,
            'inboundDelivery' => app(MessageWebhookSettings::class)->resolve($config),
            'smsDestinationUuid' => $config->sms_destination_uuid,
        ]);
    }

    protected function buildPhoneLookupValues(string $number): array
    {
        $countryCode = app(\App\Services\PhoneNumberService::class)->countryCodeForDomain();

        $e164 = formatPhoneNumber($number, $countryCode, PhoneNumberFormat::E164);
        $digitsOnly = preg_replace('/\D+/', '', $number ?? '');

        return array_values(array_unique(array_filter([
            $number,
            ltrim($number, '+'),
            '+' . ltrim($number, '+'),
            $digitsOnly,
            '+' . $digitsOnly,
            $e164,
        ])));
    }
}
