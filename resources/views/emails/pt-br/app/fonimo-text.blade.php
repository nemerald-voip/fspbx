{{-- email-template
format: text
layout: none
--}}
Entre no Fonimo para fazer e receber chamadas no seu ramal.

Domínio {{ $attributes['domain'] ?? '' }}
Usuário {{ $attributes['username'] ?? '' }}
@if(!empty($attributes['password_url']))
Obter sua senha {{ $attributes['password_url'] }}
@else
Senha {{ $attributes['password'] ?? '' }}
@endif

@if(!empty($attributes['apple_store_link']) || !empty($attributes['google_play_link']))
Baixe o aplicativo Fonimo:
@if(!empty($attributes['apple_store_link']))
App Store {{ $attributes['apple_store_link'] }}
@endif
@if(!empty($attributes['google_play_link']))
Google Play {{ $attributes['google_play_link'] }}
@endif
@endif
