{{-- email-template
format: text
layout: none
--}}
Sign in to Fonimo to make and receive calls on your extension.

Domain {{ $attributes['domain'] ?? '' }}
Username {{ $attributes['username'] ?? '' }}
@if(!empty($attributes['password_url']))
Get your password {{ $attributes['password_url'] }}
@else
Password {{ $attributes['password'] ?? '' }}
@endif

@if(!empty($attributes['apple_store_link']) || !empty($attributes['google_play_link']))
Download the Fonimo app:
@if(!empty($attributes['apple_store_link']))
App Store {{ $attributes['apple_store_link'] }}
@endif
@if(!empty($attributes['google_play_link']))
Google Play {{ $attributes['google_play_link'] }}
@endif
@endif
