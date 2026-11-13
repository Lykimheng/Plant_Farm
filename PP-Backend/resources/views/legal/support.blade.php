@extends('legal.layout')

@section('title', 'Support')

@section('content')
    <p>Need help with an order, your account or the app? We're happy to help.</p>

    <div class="card">
        <p><strong>Email</strong><br><a href="mailto:{{ config('shop.support_email') }}">{{ config('shop.support_email') }}</a></p>
        <p style="margin-bottom: 0"><strong>Phone</strong><br><a href="tel:{{ preg_replace('/[^+\d]/', '', config('shop.support_phone')) }}">{{ config('shop.support_phone') }}</a></p>
    </div>

    <h2>Deleting your account</h2>
    <p>Open the app and go to Profile → Delete account. Your profile, photo, orders, reviews, saved plants and notifications are removed straight away. If you can't sign in, email us from the address on the account and we'll delete it for you.</p>

    <h2>Reporting a review</h2>
    <p>Tap the menu on any review to report it or to block its author. We look at every report within 24 hours.</p>
@endsection
