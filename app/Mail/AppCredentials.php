<?php

namespace App\Mail;

use App\Models\DefaultSettings;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\URL;

class AppCredentials extends BaseMailable
{
    public function __construct(array $attributes)
    {
        $attributes += DefaultSettings::where('default_setting_category', 'mobile_apps')
            ->whereIn('default_setting_subcategory', ['apple_store_link', 'windows_link', 'google_play_link', 'mac_link'])
            ->pluck('default_setting_value', 'default_setting_subcategory')->all();
        $payload = json_encode([
            'domain' => $attributes['domain'] ?? '',
            'username' => $attributes['username'] ?? '',
            'password' => $attributes['password'] ?? '',
        ]);

        $attributes['qrCodeUrl'] = URL::temporarySignedRoute(
            'appsMobileAppQr',
            now()->addDays(30),
            ['payload' => Crypt::encryptString($payload)]
        );

        $attributes['email_subject'] = config('app.name', 'FS PBX').' App Credentials';

        parent::__construct($attributes);
        $this->useEmailTemplate('app', 'credentials');
    }

    public function content(): Content
    {
        return $this->databaseTemplateContent(new Content(
            view: 'emails.en-us.app.credentials',
            text: 'emails.en-us.app.credentials-text',
        ));
    }
}
