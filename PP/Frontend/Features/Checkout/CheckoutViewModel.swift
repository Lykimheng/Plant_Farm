//
//  CheckoutViewModel.swift
//  PP
//
//  Created by Ly Kimheng on 17/6/26.
//

import CoreLocation
import SwiftUI
import Combine

@MainActor
final class CheckoutViewModel: ObservableObject {
    struct TypedPlace {
        let address: String
        var suggestions: [CLLocationCoordinate2D]
        var isConfirmed = false

        var coordinate: CLLocationCoordinate2D? { suggestions.first }
    }

    // the server's limit, which counts a Khmer letter with its vowel signs as several
    private static let maxNotesLength = 500

    @Published var selectedDelivery: DeliveryOption = .standard
    @Published var selectedPayment = PaymentMethod.with(
        id: UserDefaults.standard.string(forKey: "preferredPaymentMethod") ?? PaymentMethod.abaKHQR.id
    )
    @Published var specialNotes = "" {
        didSet {
            guard specialNotes.unicodeScalars.count > Self.maxNotesLength else { return }
            specialNotes = String(String.UnicodeScalarView(specialNotes.unicodeScalars.prefix(Self.maxNotesLength)))
        }
    }
    @Published var contactPhone = ""
    @Published var addressOverride = ""
    @Published private(set) var typedPlace: TypedPlace?
    @Published private(set) var isPlacingOrder = false
    @Published private(set) var errorMessage: LocalizedStringResource?
    @Published var placedOrder: OrderModel?

    let deliveryOptions = DeliveryOption.all
    let paymentMethods = PaymentMethod.all

    var deliveryFee: Double { selectedDelivery.fee }

    func total(subtotal: Double) -> Double { subtotal + deliveryFee }

    func deliveryAddress(from resolved: String) -> String {
        addressOverride.isBlank ? resolved : addressOverride.trimmed
    }

    func canPlaceOrder(cart: CartStore, address: String) -> Bool {
        !cart.isEmpty && !isPlacingOrder && missingDetail(address: address) == nil
    }

    func missingDetail(address: String) -> LocalizedStringResource? {
        if deliveryAddress(from: address).isBlank { return "Add a delivery address to continue" }
        return isPhoneNumber(phone) ? nil : "Add a phone number the driver can call you on."
    }

    private var phone: String { contactPhone.trimmed.withPlainDigits }

    private func isPhoneNumber(_ text: String) -> Bool {
        (8...15).contains(text.count(where: \.isNumber)) && text.wholeMatch(of: #/\+?[0-9 ().-]{1,19}/#) != nil
    }

    func suggestPhone(from orders: [OrderModel]) {
        guard contactPhone.isBlank, let last = orders.first(where: { !$0.contactPhone.isBlank }) else { return }
        contactPhone = last.contactPhone
    }

    // MARK: - Map

    // SwiftUI skips a change that lands in the same frame as another, so the latest address is read again here
    func findOnMap(_ typedAddress: () -> String) async {
        var address = typedAddress()
        while !address.isBlank, typedPlace?.address != address {
            try? await Task.sleep(for: .seconds(0.8))   // until they stop typing
            guard !Task.isCancelled else { return }

            if typedAddress() == address {
                let suggestions = await AddressLookup.places(for: address)
                guard !Task.isCancelled else { return }
                typedPlace = TypedPlace(address: address, suggestions: suggestions)
            }
            address = typedAddress()
        }
    }

    // only the customer knows which of the streets with that number is theirs
    func confirmTypedPlace(isRight: Bool) {
        guard var place = typedPlace else { return }
        place.isConfirmed = isRight
        if !isRight { place.suggestions = Array(place.suggestions.dropFirst()) }
        typedPlace = place
    }

    private func confirmedCoordinate(of address: String) -> CLLocationCoordinate2D? {
        guard let typedPlace, typedPlace.isConfirmed, typedPlace.address == address else { return nil }
        return typedPlace.coordinate
    }

    // MARK: - Order

    func placeOrder(cart: CartStore, orders: OrdersStore, address: String, coordinate: CLLocationCoordinate2D?) async {
        guard !isPlacingOrder else { return }

        let deliveryTo = deliveryAddress(from: address)
        guard !cart.isEmpty, !deliveryTo.isBlank else {
            errorMessage = "Add a delivery address before placing the order."
            return
        }

        isPlacingOrder = true
        errorMessage = nil
        defer { isPlacingOrder = false }

        do {
            let order = try await orders.placeOrder(
                orderNumber: OrderNumber.generate(),
                items: cart.items,
                total: total(subtotal: cart.subtotal),
                deliveryAddress: deliveryTo,
                contactPhone: phone,
                deliveryNotes: specialNotes.trimmed,
                coordinate: coordinate ?? confirmedCoordinate(of: deliveryTo),
                deliveryOption: selectedDelivery.id,
                paymentMethod: selectedPayment
            )
            cart.clear()
            placedOrder = order
        } catch {
            errorMessage = error.userMessage
            AppLog.network("place order", error)
        }
    }
}
