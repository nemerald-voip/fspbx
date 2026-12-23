{{-- email-template
format: text
layout: none
--}}
Войдите в Fonimo, чтобы звонить и принимать вызовы на свой добавочный номер.

Домен {{ $attributes['domain'] ?? '' }}
Имя пользователя {{ $attributes['username'] ?? '' }}
@if(!empty($attributes['password_url']))
Получить пароль {{ $attributes['password_url'] }}
@else
Пароль {{ $attributes['password'] ?? '' }}
@endif

@if(!empty($attributes['apple_store_link']) || !empty($attributes['google_play_link']))
Скачайте приложение Fonimo:
@if(!empty($attributes['apple_store_link']))
App Store {{ $attributes['apple_store_link'] }}
@endif
@if(!empty($attributes['google_play_link']))
Google Play {{ $attributes['google_play_link'] }}
@endif
@endif
