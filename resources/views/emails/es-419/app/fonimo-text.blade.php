{{-- email-template
format: text
layout: none
--}}
Inicia sesión en Fonimo para hacer y recibir llamadas en tu extensión.

Dominio {{ $attributes['domain'] ?? '' }}
Usuario {{ $attributes['username'] ?? '' }}
@if(!empty($attributes['password_url']))
Obtener tu contraseña {{ $attributes['password_url'] }}
@else
Contraseña {{ $attributes['password'] ?? '' }}
@endif

@if(!empty($attributes['apple_store_link']) || !empty($attributes['google_play_link']))
Descarga la aplicación Fonimo:
@if(!empty($attributes['apple_store_link']))
App Store {{ $attributes['apple_store_link'] }}
@endif
@if(!empty($attributes['google_play_link']))
Google Play {{ $attributes['google_play_link'] }}
@endif
@endif
