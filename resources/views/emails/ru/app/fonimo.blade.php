{{-- email-template
version: 1.0.2
language: ru
category: app
subcategory: fonimo
format: html
layout: standard
subject: Данные для входа в Fonimo
description: Данные для входа в Fonimo
--}}
@extends('emails.ru.email_layout')

@section('content')
<p>Войдите в Fonimo, чтобы звонить и принимать вызовы на свой добавочный номер.</p>
<p><strong>Домен</strong> {{ $attributes['domain'] ?? '' }}<br>
<strong>Имя пользователя</strong> {{ $attributes['username'] ?? '' }}</p>
@if(!empty($attributes['password_url']))
<p><a href="{{ $attributes['password_url'] }}">Получить пароль</a></p>
@else
<p><strong>Пароль</strong> {{ $attributes['password'] ?? '' }}</p>
@endif
@if(!empty($attributes['apple_store_link']) || !empty($attributes['google_play_link']))
<p>Скачайте приложение Fonimo:
@if(!empty($attributes['apple_store_link']))<br><a href="{{ $attributes['apple_store_link'] }}">App Store</a>@endif
@if(!empty($attributes['google_play_link']))<br><a href="{{ $attributes['google_play_link'] }}">Google Play</a>@endif
</p>
@endif
@endsection
