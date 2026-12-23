@extends('legal.layout')

@section('title', 'Privacy Policy')

@section('content')
    <p class="muted">Last updated 23 December 2026</p>

    <p>Plant Farm is a plant shop and plant-care app. This policy explains what information we collect when you use it, why, and the choices you have.</p>

    <h2>Information you give us</h2>
    <p>When you create an account we store your name, email address, city and, if you add one, a profile photo. Your password is stored only in a hashed form that nobody can read. When you order we store the plants you bought, your delivery address, phone number and delivery notes, how you chose to pay and whether the order has been paid. We also store the reviews and ratings you post and the plants you save to My Plants.</p>

    <h2>Information that stays on your device</h2>
    <p>Photos you take or choose for plant identification are analysed on your device and are never uploaded. Your scan history, cart, wishlist and app settings are kept on your device only, except for your language if you allow notifications.</p>

    <h2>Location, camera and photos</h2>
    <p>If you allow location access, we use it to suggest your delivery address at checkout. When you order to that address, your phone's position is saved with the order so the driver can find you. An address you type yourself is looked up on Apple Maps instead, and that location is saved only if you confirm it. We never track your location in the background. The camera and photo library are used to identify plants and to set a profile photo; only a profile photo you choose is uploaded.</p>

    <h2>Your delivery</h2>
    <p>The driver who accepts your order can see your name, phone number, address, location and notes until the delivery is finished, and not after that. The driver's map comes from OpenStreetMap, and directions open in Google Maps or Apple Maps. Those services receive the location or address, but not your name or phone number. The driver may take a photo of the plants where they left them, which only you and the shop can see.</p>

    <h2>Payments</h2>
    <p>Online payments are processed by ABA Bank through ABA PayWay. Card details are entered on ABA's secure page and go directly to ABA; Plant Farm never sees or stores them. To take a payment we send ABA your name, email address, the items in the order and the amount.</p>

    <h2>Notifications</h2>
    <p>If you allow notifications, we store a code that Apple gives your phone and the language you use in the app, so we can tell you when something happens with your order. These messages go through Apple and contain your order number and what happened, but not your name, your address or what you bought. We delete the code when you log out or delete your account, or the next time you open the app after turning notifications off in Settings.</p>

    <h2>How we use your information</h2>
    <p>We use your information to run your account, deliver your orders, show your reviews, send you updates about your orders and answer your questions. We don't sell your information, show ads or track you across other apps and websites.</p>

    <h2>Who can see it</h2>
    <p>Your name, profile photo and reviews are visible to other people who use the app. Shop staff can see your orders and delivery details so they can fulfil them, and a driver can see what they need to bring you an order. Apart from ABA Bank for payments, Apple for notifications and the map services above, we don't share your information with anyone unless the law requires it, and we only work with partners that protect it at least as well as this policy does.</p>

    <h2>Keeping and deleting your information</h2>
    <p>We keep your information for as long as you have an account. You can delete your account at any time in the app, from Profile → Delete account. That permanently removes your profile, photo, orders, delivery photos, reviews, saved plants and notifications from our servers. For the driver's records we keep only that a delivery was made, when, and any cash collected, with nothing that says it was yours. An order that is paid or on its way has to be delivered first.</p>

    <h2>Security</h2>
    <p>Your information travels over an encrypted connection, passwords are hashed, and your sign-in is stored in your device's Keychain. No system is perfectly secure, so please use a password you don't use anywhere else.</p>

    <h2>Children</h2>
    <p>Plant Farm is not directed at children under 13, and we don't knowingly collect information from them.</p>

    <h2>Changes and contact</h2>
    <p>If this policy changes we'll update this page and the date above. For any question or request about your information, contact us at <a href="mailto:{{ config('shop.support_email') }}">{{ config('shop.support_email') }}</a>.</p>
@endsection
