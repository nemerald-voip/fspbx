<?php

use App\Mail\AppCredentials;
use App\Mail\FonimoCredentials;
use App\Services\MobileApps\FonimoProvider;
use App\Services\MobileApps\RingotelProvider;

return [
    'providers' => [
        'ringotel' => [
            'label' => 'Ringotel',
            'driver' => RingotelProvider::class,
            'credentials_mail' => AppCredentials::class,
        ],
        'fonimo' => [
            'label' => 'Fonimo',
            'driver' => FonimoProvider::class,
            'credentials_mail' => FonimoCredentials::class,
        ],
    ],
];
