<?php

namespace App\Mail;

use App\Services\MobileApps\MobileAppSettings;
use Illuminate\Mail\Mailables\Content;

class FonimoCredentials extends BaseMailable
{
    public function __construct(array $attributes)
    {
        // Fonimo keeps its own download links; templates use the same names as the Ringotel email.
        $attributes += [
            'apple_store_link' => MobileAppSettings::value('fonimo_apple_store_link', ''),
            'google_play_link' => MobileAppSettings::value('fonimo_google_play_link', ''),
        ];
        $attributes['email_subject'] = 'Fonimo app credentials';
        parent::__construct($attributes);
        $this->useEmailTemplate('app', 'fonimo');
    }

    public function content(): Content
    {
        return $this->databaseTemplateContent(new Content(
            view: 'emails.en-us.app.fonimo',
            text: 'emails.en-us.app.fonimo-text',
        ));
    }
}
