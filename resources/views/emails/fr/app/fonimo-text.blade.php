{{-- email-template
format: text
layout: none
--}}
Connectez-vous à Fonimo pour passer et recevoir des appels sur votre poste.

Domaine {{ $attributes['domain'] ?? '' }}
Identifiant {{ $attributes['username'] ?? '' }}
@if(!empty($attributes['password_url']))
Obtenir votre mot de passe {{ $attributes['password_url'] }}
@else
Mot de passe {{ $attributes['password'] ?? '' }}
@endif

@if(!empty($attributes['apple_store_link']) || !empty($attributes['google_play_link']))
Téléchargez l’application Fonimo :
@if(!empty($attributes['apple_store_link']))
App Store {{ $attributes['apple_store_link'] }}
@endif
@if(!empty($attributes['google_play_link']))
Google Play {{ $attributes['google_play_link'] }}
@endif
@endif
