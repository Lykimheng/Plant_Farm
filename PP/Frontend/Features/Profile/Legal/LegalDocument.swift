//
//  LegalDocument.swift
//  PP
//
//  Created by Ly Kimheng on 11/11/26.
//

import Foundation

struct LegalDocument: Identifiable {
    struct Section: Identifiable {
        let id = UUID()
        let heading: LocalizedStringResource
        let body: LocalizedStringResource
    }

    let id: String
    let title: LocalizedStringResource
    let icon: String
    let lastUpdated: Date
    let intro: LocalizedStringResource
    let sections: [Section]

    private static func date(_ year: Int, _ month: Int, _ day: Int) -> Date {
        DateComponents(calendar: Calendar(identifier: .gregorian), year: year, month: month, day: day).date ?? .now
    }

    static let privacyPolicy = LegalDocument(
        id: "privacy",
        title: "Privacy Policy",
        icon: Icons.privacy,
        lastUpdated: date(2026, 12, 23),
        intro: "Plant Farm is a plant shop and plant-care app. This policy explains what information we collect when you use it, why, and the choices you have.",
        sections: [
            Section(
                heading: "Information you give us",
                body: "When you create an account we store your name, email address, city and, if you add one, a profile photo. Your password is stored only in a hashed form that nobody can read. When you order we store the plants you bought, your delivery address, phone number and delivery notes, how you chose to pay and whether the order has been paid. We also store the reviews and ratings you post and the plants you save to My Plants."
            ),
            Section(
                heading: "Information that stays on your device",
                body: "Photos you take or choose for plant identification are analysed on your device and are never uploaded. Your scan history, cart, wishlist and app settings are kept on your device only, except for your language if you allow notifications."
            ),
            Section(
                heading: "Location, camera and photos",
                body: "If you allow location access, we use it to suggest your delivery address at checkout. When you order to that address, your phone's position is saved with the order so the driver can find you. An address you type yourself is looked up on Apple Maps instead, and that location is saved only if you confirm it. We never track your location in the background. The camera and photo library are used to identify plants and to set a profile photo; only a profile photo you choose is uploaded."
            ),
            Section(
                heading: "Your delivery",
                body: "The driver who accepts your order can see your name, phone number, address, location and notes until the delivery is finished, and not after that. The driver's map comes from OpenStreetMap, and directions open in Google Maps or Apple Maps. Those services receive the location or address, but not your name or phone number. The driver may take a photo of the plants where they left them, which only you and the shop can see."
            ),
            Section(
                heading: "Payments",
                body: "Online payments are processed by ABA Bank through ABA PayWay. Card details are entered on ABA's secure page and go directly to ABA; Plant Farm never sees or stores them. To take a payment we send ABA your name, email address, the items in the order and the amount."
            ),
            Section(
                heading: "Notifications",
                body: "If you allow notifications, we store a code that Apple gives your phone and the language you use in the app, so we can tell you when something happens with your order. These messages go through Apple and contain your order number and what happened, but not your name, your address or what you bought. We delete the code when you log out or delete your account, or the next time you open the app after turning notifications off in Settings."
            ),
            Section(
                heading: "How we use your information",
                body: "We use your information to run your account, deliver your orders, show your reviews, send you updates about your orders and answer your questions. We don't sell your information, show ads or track you across other apps and websites."
            ),
            Section(
                heading: "Who can see it",
                body: "Your name, profile photo and reviews are visible to other people who use the app. Shop staff can see your orders and delivery details so they can fulfil them, and a driver can see what they need to bring you an order. Apart from ABA Bank for payments, Apple for notifications and the map services above, we don't share your information with anyone unless the law requires it, and we only work with partners that protect it at least as well as this policy does."
            ),
            Section(
                heading: "Keeping and deleting your information",
                body: "We keep your information for as long as you have an account. You can delete your account at any time from Profile → Delete account. That permanently removes your profile, photo, orders, delivery photos, reviews, saved plants and notifications from our servers. For the driver's records we keep only that a delivery was made, when, and any cash collected, with nothing that says it was yours. An order that is paid or on its way has to be delivered first."
            ),
            Section(
                heading: "Security",
                body: "Your information travels over an encrypted connection, passwords are hashed, and your sign-in is stored in your device's Keychain. No system is perfectly secure, so please use a password you don't use anywhere else."
            ),
            Section(
                heading: "Children",
                body: "Plant Farm is not directed at children under 13, and we don't knowingly collect information from them."
            ),
            Section(
                heading: "Changes and contact",
                body: "If this policy changes we'll update this page and the date above. For any question or request about your information, contact us at \(HelpContact.email)."
            )
        ]
    )

    static let termsOfUse = LegalDocument(
        id: "terms",
        title: "Terms of Use",
        icon: Icons.document,
        lastUpdated: date(2026, 11, 11),
        intro: "These terms apply when you use Plant Farm. By creating an account or placing an order you agree to them.",
        sections: [
            Section(
                heading: "Your account",
                body: "Give accurate details when you sign up and keep your password to yourself; you're responsible for what happens in your account. If you're under 18, use Plant Farm with a parent or guardian's permission."
            ),
            Section(
                heading: "Orders and payment",
                body: "Prices are in US dollars, and the delivery fee is shown at checkout before you place an order. You can pay with ABA KHQR, a card through ABA PayWay, or cash on delivery. An order is accepted once the shop confirms it. You can cancel an order yourself while it is pending and unpaid; after that, contact us and we'll help."
            ),
            Section(
                heading: "Delivery",
                body: "Delivery times are estimates. Plants are living things and can look a little different from their photos. If a plant arrives damaged, send us a photo within 48 hours of delivery and we'll replace it."
            ),
            Section(
                heading: "Reviews and community rules",
                body: "Reviews must be honest and about the plant. We don't tolerate objectionable content or abusive behaviour: no hate speech, harassment, threats, sexual content, spam or anything illegal. You can report a review or block its author from the menu on the review. We look at reports within 24 hours, remove reviews that break these rules and may suspend or delete the accounts behind them."
            ),
            Section(
                heading: "Plant identification",
                body: "Scan gives a best guess at a plant's name and health from a photo. It can be wrong, so don't rely on it to decide whether a plant is safe to eat or safe around children and pets."
            ),
            Section(
                heading: "Our content",
                body: "The app, its design and its content belong to Plant Farm. You may use them for your own personal, non-commercial purposes."
            ),
            Section(
                heading: "Ending your account",
                body: "You can delete your account at any time from Profile → Delete account. We may suspend or close accounts that break these terms."
            ),
            Section(
                heading: "Liability",
                body: "We work to keep Plant Farm accurate and available, but it is provided as it is, without guarantees. As far as the law allows, Plant Farm is not liable for indirect losses that result from using the app."
            ),
            Section(
                heading: "Changes and contact",
                body: "We may update these terms from time to time; the date above shows the latest version. Questions? Contact us at \(HelpContact.email)."
            )
        ]
    )
}
