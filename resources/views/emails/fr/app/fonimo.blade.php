{{-- email-template
version: 1.0.2
language: fr
category: app
subcategory: fonimo
format: html
layout: standard
subject: Vos identifiants Fonimo
description: Vos identifiants Fonimo
--}}
@extends('emails.fr.email_layout')

@section('content')
<p>Connectez-vous à Fonimo pour passer et recevoir des appels sur votre poste.</p>
<p><strong>Domaine</strong> {{ $attributes['domain'] ?? '' }}<br>
<strong>Identifiant</strong> {{ $attributes['username'] ?? '' }}</p>
@if(!empty($attributes['password_url']))
<p><a href="{{ $attributes['password_url'] }}">Obtenir votre mot de passe</a></p>
@else
<p><strong>Mot de passe</strong> {{ $attributes['password'] ?? '' }}</p>
@endif
@if(!empty($attributes['apple_store_link']) || !empty($attributes['google_play_link']))
<p>Téléchargez l’application Fonimo :
@if(!empty($attributes['apple_store_link']))<br><a href="{{ $attributes['apple_store_link'] }}">App Store</a>@endif
@if(!empty($attributes['google_play_link']))<br><a href="{{ $attributes['google_play_link'] }}">Google Play</a>@endif
</p>
@endif
@endsection
