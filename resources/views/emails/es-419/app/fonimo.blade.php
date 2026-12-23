{{-- email-template
version: 1.0.2
language: es-419
category: app
subcategory: fonimo
format: html
layout: standard
subject: Tus credenciales de Fonimo
description: Tus credenciales de Fonimo
--}}
@extends('emails.es-419.email_layout')

@section('content')
<p>Inicia sesión en Fonimo para hacer y recibir llamadas en tu extensión.</p>
<p><strong>Dominio</strong> {{ $attributes['domain'] ?? '' }}<br>
<strong>Usuario</strong> {{ $attributes['username'] ?? '' }}</p>
@if(!empty($attributes['password_url']))
<p><a href="{{ $attributes['password_url'] }}">Obtener tu contraseña</a></p>
@else
<p><strong>Contraseña</strong> {{ $attributes['password'] ?? '' }}</p>
@endif
@if(!empty($attributes['apple_store_link']) || !empty($attributes['google_play_link']))
<p>Descarga la aplicación Fonimo:
@if(!empty($attributes['apple_store_link']))<br><a href="{{ $attributes['apple_store_link'] }}">App Store</a>@endif
@if(!empty($attributes['google_play_link']))<br><a href="{{ $attributes['google_play_link'] }}">Google Play</a>@endif
</p>
@endif
@endsection
