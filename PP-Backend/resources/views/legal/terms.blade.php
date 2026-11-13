@extends('legal.layout')

@section('title', 'Terms of Use')

@section('content')
    <p class="muted">Last updated 11 November 2026</p>

    <p>These terms apply when you use Plant Farm. By creating an account or placing an order you agree to them.</p>

    <h2>Your account</h2>
    <p>Give accurate details when you sign up and keep your password to yourself; you're responsible for what happens in your account. If you're under 18, use Plant Farm with a parent or guardian's permission.</p>

    <h2>Orders and payment</h2>
    <p>Prices are in US dollars, and the delivery fee is shown at checkout before you place an order. You can pay with ABA KHQR, a card through ABA PayWay, or cash on delivery. An order is accepted once the shop confirms it. You can cancel an order yourself while it is pending and unpaid; after that, contact us and we'll help.</p>

    <h2>Delivery</h2>
    <p>Delivery times are estimates. Plants are living things and can look a little different from their photos. If a plant arrives damaged, send us a photo within 48 hours of delivery and we'll replace it.</p>

    <h2>Reviews and community rules</h2>
    <p>Reviews must be honest and about the plant. We don't tolerate objectionable content or abusive behaviour: no hate speech, harassment, threats, sexual content, spam or anything illegal. You can report a review or block its author from the menu on the review. We look at reports within 24 hours, remove reviews that break these rules and may suspend or delete the accounts behind them.</p>

    <h2>Plant identification</h2>
    <p>Scan gives a best guess at a plant's name and health from a photo. It can be wrong, so don't rely on it to decide whether a plant is safe to eat or safe around children and pets.</p>

    <h2>Our content</h2>
    <p>The app, its design and its content belong to Plant Farm. You may use them for your own personal, non-commercial purposes.</p>

    <h2>Ending your account</h2>
    <p>You can delete your account at any time in the app, from Profile → Delete account. We may suspend or close accounts that break these terms.</p>

    <h2>Liability</h2>
    <p>We work to keep Plant Farm accurate and available, but it is provided as it is, without guarantees. As far as the law allows, Plant Farm is not liable for indirect losses that result from using the app.</p>

    <h2>Changes and contact</h2>
    <p>We may update these terms from time to time; the date above shows the latest version. Questions? Contact us at <a href="mailto:{{ config('shop.support_email') }}">{{ config('shop.support_email') }}</a>.</p>
@endsection
