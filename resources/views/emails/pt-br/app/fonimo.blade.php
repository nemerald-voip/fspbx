{{-- email-template
version: 1.0.2
language: pt-br
category: app
subcategory: fonimo
format: html
layout: standard
subject: Seu acesso ao Fonimo
description: Seu acesso ao Fonimo
--}}
@extends('emails.pt-br.email_layout')

@section('content')
<p>Entre no Fonimo para fazer e receber chamadas no seu ramal.</p>
<p><strong>Domínio</strong> {{ $attributes['domain'] ?? '' }}<br>
<strong>Usuário</strong> {{ $attributes['username'] ?? '' }}</p>
@if(!empty($attributes['password_url']))
<p><a href="{{ $attributes['password_url'] }}">Obter sua senha</a></p>
@else
<p><strong>Senha</strong> {{ $attributes['password'] ?? '' }}</p>
@endif
@if(!empty($attributes['apple_store_link']) || !empty($attributes['google_play_link']))
<p>Baixe o aplicativo Fonimo:
@if(!empty($attributes['apple_store_link']))<br><a href="{{ $attributes['apple_store_link'] }}">App Store</a>@endif
@if(!empty($attributes['google_play_link']))<br><a href="{{ $attributes['google_play_link'] }}">Google Play</a>@endif
</p>
@endif
@endsection
