//
//  CheckoutView.swift
//  PP
//
//  Created by Ly Kimheng on 26/12/25.
//

import CoreLocation
import SwiftUI

struct CheckoutView: View {
    @StateObject private var viewModel = CheckoutViewModel()
    @EnvironmentObject private var cart: CartStore
    @EnvironmentObject private var user: UserStore
    @EnvironmentObject private var location: LocationManager
    @EnvironmentObject private var orders: OrdersStore
    @EnvironmentObject private var catalog: PlantsStore
    @EnvironmentObject private var router: AppRouter

    @State private var isEditingAddress = false
    @State private var showLocationSettings = false

    private var resolvedAddress: String {
        location.userAddress.isBlank ? user.location : location.userAddress
    }

    private var deliveryAddress: String {
        viewModel.deliveryAddress(from: resolvedAddress)
    }

    // the phone's position only belongs to the address suggested from it
    private var suggestedCoordinate: CLLocationCoordinate2D? {
        viewModel.addressOverride.isBlank && !location.userAddress.isBlank ? location.userLocation : nil
    }

    private var typedAddress: String {
        suggestedCoordinate == nil ? deliveryAddress : ""
    }

    var body: some View {
        Group {
            if !user.isLoggedIn {
                SignInRequiredView(message: "Sign in to check out and place your order.")
            } else if cart.isEmpty {
                EmptyStateView(
                    icon: "cart",
                    title: "Nothing to check out",
                    message: "Your cart is empty."
                )
            } else {
                content
            }
        }
        .background(Theme.background)
        .navigationTitle("Checkout")
        .navigationBarTitleDisplayMode(.inline)
        .toolbar(.hidden, for: .tabBar)
        .task {
            location.requestPermissionIfNeeded()
            if orders.orders.isEmpty { await orders.load(userId: user.id) }
            viewModel.suggestPhone(from: orders.orders)
        }
        .task(id: typedAddress) { await viewModel.findOnMap { typedAddress } }
        .locationSettingsAlert(isPresented: $showLocationSettings)
        .onChange(of: viewModel.placedOrder) { _, order in
            guard let order else { return }
            // a placed order can't go back to checkout, so payment takes its place
            if order.paymentMethod.paysOnline {
                router.replaceTop(with: .payment(order))
            } else {
                router.push(.orderPlaced(order))
            }
        }
    }

    private var content: some View {
        ScrollView {
            VStack(spacing: Theme.Spacing.lg) {
                mapPreview
                addressCard
                deliveryOptions
                paymentMethods
                specialNotes
                orderSummary
            }
            .padding(.horizontal, Theme.Spacing.lg)
            .padding(.vertical, Theme.Spacing.lg)
            .readableWidth()
        }
        .scrollDismissesKeyboard(.interactively)
        .safeAreaInset(edge: .bottom) { confirmBar }
    }

    // MARK: - Map

    @ViewBuilder
    private var mapPreview: some View {
        let typedPlace = viewModel.typedPlace?.address == typedAddress ? viewModel.typedPlace : nil
        let phonePosition = deliveryAddress.isBlank ? location.userLocation : nil

        if let coordinate = suggestedCoordinate ?? typedPlace?.coordinate ?? phonePosition {
            VStack(spacing: Theme.Spacing.xs) {
                AppleMapView(coordinate: coordinate)
                    .frame(height: 180)
                    .clipShape(RoundedRectangle(cornerRadius: Theme.Radius.lg, style: .continuous))

                if typedPlace?.isConfirmed == false { placeQuestion }
            }
        } else {
            RoundedRectangle(cornerRadius: Theme.Radius.lg, style: .continuous)
                .fill(Theme.surfaceAlt)
                .frame(height: 180)
                .overlay {
                    VStack(spacing: Theme.Spacing.sm) {
                        if !viewModel.addressOverride.isBlank || location.userLocation != nil {
                            if typedPlace == nil {
                                ProgressView()
                                Text("Finding this address on the map…")
                                    .font(.system(size: 12))
                                    .foregroundStyle(Theme.textTertiary)
                            } else {
                                Image(systemName: "mappin.slash")
                                    .font(.system(size: 22))
                                    .foregroundStyle(Theme.textTertiary)
                                Text("We couldn't find this address on the map. The driver will go by what you typed.")
                                    .font(.system(size: 12))
                                    .foregroundStyle(Theme.textTertiary)
                                    .multilineTextAlignment(.center)
                            }
                        } else if location.isDenied {
                            Image(systemName: "location.slash")
                                .font(.system(size: 22))
                                .foregroundStyle(Theme.textTertiary)
                            Text("Location is off — type your address below.")
                                .font(.system(size: 12))
                                .foregroundStyle(Theme.textTertiary)
                                .multilineTextAlignment(.center)
                            Button("Turn on location") { showLocationSettings = true }
                                .font(.system(size: 13, weight: .semibold))
                                .foregroundStyle(Theme.brand)
                        } else {
                            ProgressView()
                            Text("Finding your location…")
                                .font(.system(size: 12))
                                .foregroundStyle(Theme.textTertiary)
                        }
                    }
                    .padding(Theme.Spacing.lg)
                }
        }
    }

    private var placeQuestion: some View {
        HStack(spacing: Theme.Spacing.md) {
            Text("Is this the right place?")
                .font(.system(size: 13))
                .foregroundStyle(Theme.textSecondary)
            Spacer()
            Button { answer(isRight: false) } label: { answerLabel("No") }
                .foregroundStyle(Theme.textSecondary)
            Button { answer(isRight: true) } label: { answerLabel("Yes") }
                .foregroundStyle(Theme.brand)
        }
        .padding(.horizontal, Theme.Spacing.sm)
    }

    private func answerLabel(_ text: LocalizedStringKey) -> some View {
        Text(text)
            .font(.system(size: 13, weight: .semibold))
            .frame(minWidth: 44, minHeight: 44)
            .contentShape(Rectangle())
    }

    private func answer(isRight: Bool) {
        withAnimation(.easeInOut(duration: 0.2)) { viewModel.confirmTypedPlace(isRight: isRight) }
    }

    // MARK: - Address

    private var addressCard: some View {
        SectionCard(title: "Delivery Address", icon: Icons.location) {
            VStack(alignment: .leading, spacing: Theme.Spacing.md) {
                if isEditingAddress {
                    AppTextField(
                        placeholder: "Street, house, floor",
                        text: $viewModel.addressOverride,
                        icon: Icons.location,
                        textContentType: .fullStreetAddress,
                        submitLabel: .done
                    )
                } else {
                    (deliveryAddress.isBlank ? Text("No address yet") : Text(deliveryAddress))
                        .font(.system(size: 14))
                        .foregroundStyle(deliveryAddress.isBlank ? Theme.textTertiary : Theme.textPrimary)
                        .fixedSize(horizontal: false, vertical: true)
                }

                AppTextField(
                    placeholder: "Contact phone",
                    text: $viewModel.contactPhone,
                    icon: Icons.phone,
                    kind: .phone,
                    textContentType: .telephoneNumber
                )
            }
        } accessory: {
            Button(isEditingAddress ? "Done" : "Edit") {
                withAnimation(.easeInOut(duration: 0.2)) { isEditingAddress.toggle() }
            }
            .font(.system(size: 13, weight: .semibold))
            .foregroundStyle(Theme.brand)
        }
    }

    // MARK: - Delivery

    private var deliveryOptions: some View {
        SectionCard(title: "Delivery Speed", icon: Icons.truck) {
            HStack(spacing: Theme.Spacing.md) {
                ForEach(viewModel.deliveryOptions) { option in
                    DeliveryOptionTile(
                        option: option,
                        isSelected: viewModel.selectedDelivery == option
                    ) {
                        withAnimation(.easeOut(duration: 0.15)) { viewModel.selectedDelivery = option }
                    }
                }
            }
        }
    }

    // MARK: - Payment

    private var paymentMethods: some View {
        SectionCard(title: "Choose way to pay", icon: Icons.card) {
            VStack(spacing: 0) {
                ForEach(viewModel.paymentMethods) { method in
                    PaymentMethodRow(
                        method: method,
                        isSelected: viewModel.selectedPayment == method
                    ) {
                        withAnimation(.easeInOut(duration: 0.2)) { viewModel.selectedPayment = method }
                    }

                    if viewModel.selectedPayment == method {
                        Text(method.hint)
                            .font(.system(size: 12))
                            .foregroundStyle(Theme.textSecondary)
                            .fixedSize(horizontal: false, vertical: true)
                            .frame(maxWidth: .infinity, alignment: .leading)
                            .padding(Theme.Spacing.md)
                            .background(Theme.brandTint, in: RoundedRectangle(cornerRadius: Theme.Radius.sm, style: .continuous))
                            .padding(.leading, 56)
                            .padding(.bottom, Theme.Spacing.sm)
                            .transition(.opacity)
                    }

                    if method != viewModel.paymentMethods.last {
                        Divider().overlay(Theme.separator).padding(.leading, 56)
                    }
                }
            }
        }
    }

    // MARK: - Notes

    private var specialNotes: some View {
        SectionCard(title: "Special Notes", icon: Icons.edit) {
            ZStack(alignment: .topLeading) {
                if viewModel.specialNotes.isEmpty {
                    Text("E.g. leave with the guard, handle carefully…")
                        .font(.system(size: 13))
                        .foregroundStyle(Theme.textTertiary)
                        .padding(.top, 8)
                        .padding(.leading, 5)
                }

                TextEditor(text: $viewModel.specialNotes)
                    .font(.system(size: 13))
                    .frame(height: 84)
                    .scrollContentBackground(.hidden)
            }
            .padding(6)
            .background(Theme.surfaceAlt, in: RoundedRectangle(cornerRadius: Theme.Radius.sm, style: .continuous))
        }
    }

    // MARK: - Summary

    private var orderSummary: some View {
        VStack(spacing: Theme.Spacing.md) {
            HStack {
                Text("Order Summary")
                    .font(.system(size: 15, weight: .bold))
                Spacer()
                Text("^[\(cart.totalCount) item](inflect: true)")
                    .font(.system(size: 13))
                    .opacity(0.8)
            }

            summaryRow(Text("Subtotal"), cart.subtotal.priceText)
            summaryRow(Text("\(Text(viewModel.selectedDelivery.name)) delivery"), viewModel.deliveryFee.priceText)

            Divider().overlay(Theme.onBrand.opacity(0.3))

            HStack {
                Text("Total")
                    .font(.system(size: 16, weight: .bold))
                Spacer()
                Text(viewModel.total(subtotal: cart.subtotal).priceText)
                    .font(.system(size: 20, weight: .bold))
                    .contentTransition(.numericText())
            }
        }
        .foregroundStyle(Theme.onBrand)
        .padding(Theme.Spacing.lg)
        .background(Theme.brandGradient, in: RoundedRectangle(cornerRadius: Theme.Radius.lg, style: .continuous))
    }

    private func summaryRow(_ label: Text, _ value: String) -> some View {
        HStack {
            label.opacity(0.85)
            Spacer()
            Text(value)
        }
        .font(.system(size: 14))
    }

    // MARK: - Confirm

    private var confirmBar: some View {
        VStack(spacing: Theme.Spacing.sm) {
            InlineError(message: viewModel.errorMessage)

            Button {
                Task {
                    await viewModel.placeOrder(
                        cart: cart,
                        orders: orders,
                        address: resolvedAddress,
                        coordinate: suggestedCoordinate
                    )
                    if viewModel.placedOrder == nil { await catalog.load() }
                }
            } label: {
                if viewModel.isPlacingOrder {
                    ProgressView().tint(Theme.onBrand)
                } else if viewModel.selectedPayment.paysOnline {
                    Text("Pay Now · \(viewModel.total(subtotal: cart.subtotal).priceText)")
                } else {
                    Text("Place Order · \(viewModel.total(subtotal: cart.subtotal).priceText)")
                }
            }
            .buttonStyle(.primary)
            .disabled(!viewModel.canPlaceOrder(cart: cart, address: resolvedAddress))

            if let missingDetail = viewModel.missingDetail(address: resolvedAddress) {
                Text(missingDetail)
                    .font(.system(size: 11.5))
                    .foregroundStyle(Theme.textTertiary)
                    .multilineTextAlignment(.center)
            }
        }
        .padding(Theme.Spacing.lg)
        .readableWidth()
        .background(.regularMaterial)
        .overlay(alignment: .top) {
            Rectangle().fill(Theme.separator).frame(height: 0.7)
        }
    }
}

// MARK: - Rows

struct DeliveryOptionTile: View {
    let option: DeliveryOption
    let isSelected: Bool
    let onTap: () -> Void

    var body: some View {
        Button(action: onTap) {
            VStack(alignment: .leading, spacing: 4) {
                Text(option.name)
                    .font(.system(size: 13, weight: .semibold))
                Text(option.fee.priceText)
                    .font(.system(size: 18, weight: .bold))
                Text(option.duration)
                    .font(.system(size: 11))
                    .opacity(0.8)
            }
            .frame(maxWidth: .infinity, alignment: .leading)
            .padding(Theme.Spacing.md)
            .foregroundStyle(isSelected ? Theme.onBrand : Theme.textPrimary)
            .background(
                isSelected ? Theme.brand : Theme.surfaceAlt,
                in: RoundedRectangle(cornerRadius: Theme.Radius.md, style: .continuous)
            )
        }
        .buttonStyle(.pressable)
        .accessibilityAddTraits(isSelected ? [.isButton, .isSelected] : .isButton)
    }
}

struct PaymentMethodRow: View {
    let method: PaymentMethod
    let isSelected: Bool
    let onTap: () -> Void

    private static let detailColor = Color(light: 0x697386, dark: 0x9AA5A4)

    var body: some View {
        Button(action: onTap) {
            HStack(spacing: Theme.Spacing.md) {
                PaymentMethodIcon(method: method)

                VStack(alignment: .leading, spacing: 4) {
                    Text(method.name)
                        .font(.system(size: 14, weight: .medium))
                        .foregroundStyle(Theme.textPrimary)

                    if method == .card {
                        PaymentBrandMarks()
                            .accessibilityElement(children: .ignore)
                            .accessibilityLabel(Text(method.detail))
                    } else {
                        Text(method.detail)
                            .font(.system(size: 11.5))
                            .foregroundStyle(Self.detailColor)
                    }
                }

                Spacer()

                Image(systemName: isSelected ? "largecircle.fill.circle" : "circle")
                    .font(.system(size: 19))
                    .foregroundStyle(isSelected ? Theme.brand : Theme.textTertiary.opacity(0.6))
            }
            .padding(.vertical, Theme.Spacing.sm)
            .contentShape(Rectangle())
        }
        .buttonStyle(.plain)
        .accessibilityAddTraits(isSelected ? [.isButton, .isSelected] : .isButton)
    }
}

/// Titled block used across checkout, orders and profile.
struct SectionCard<Content: View, Accessory: View>: View {
    let title: LocalizedStringResource
    var icon: String?
    @ViewBuilder var content: () -> Content
    @ViewBuilder var accessory: () -> Accessory

    var body: some View {
        VStack(alignment: .leading, spacing: Theme.Spacing.md) {
            HStack(spacing: Theme.Spacing.sm) {
                if let icon {
                    Image(systemName: icon)
                        .font(.system(size: 14, weight: .semibold))
                        .foregroundStyle(Theme.brand)
                }
                Text(title)
                    .font(.system(size: 15, weight: .bold))
                    .foregroundStyle(Theme.textPrimary)
                Spacer()
                accessory()
            }

            content()
        }
        .frame(maxWidth: .infinity, alignment: .leading)
        .cardSurface(padding: Theme.Spacing.lg)
    }
}

extension SectionCard where Accessory == EmptyView {
    init(title: LocalizedStringResource, icon: String? = nil, @ViewBuilder content: @escaping () -> Content) {
        self.init(title: title, icon: icon, content: content, accessory: { EmptyView() })
    }
}

#Preview {
    NavigationStack {
        CheckoutView()
            .environmentObject(CartStore())
            .environmentObject(UserStore())
            .environmentObject(LocationManager())
            .environmentObject(OrdersStore())
            .environmentObject(PlantsStore())
            .environmentObject(AppRouter())
    }
}
