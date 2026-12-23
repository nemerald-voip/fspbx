{{-- email-template
version: 1.0.2
language: en-us
category: app
subcategory: fonimo
format: html
layout: standard
subject: Your Fonimo login
description: Your Fonimo login
--}}
@extends('emails.email_layout')

@section('content')
<p>Sign in to Fonimo to make and receive calls on your extension.</p>
<p><strong>Domain</strong> {{ $attributes['domain'] ?? '' }}<br>
<strong>Username</strong> {{ $attributes['username'] ?? '' }}</p>
@if(!empty($attributes['password_url']))
<p><a href="{{ $attributes['password_url'] }}">Get your password</a></p>
@else
<p><strong>Password</strong> {{ $attributes['password'] ?? '' }}</p>
@endif
@if(!empty($attributes['apple_store_link']) || !empty($attributes['google_play_link']))
<p>Download the Fonimo app:
@if(!empty($attributes['apple_store_link']))<br><a href="{{ $attributes['apple_store_link'] }}">App Store</a>@endif
@if(!empty($attributes['google_play_link']))<br><a href="{{ $attributes['google_play_link'] }}">Google Play</a>@endif
</p>
@endif
@endsection
