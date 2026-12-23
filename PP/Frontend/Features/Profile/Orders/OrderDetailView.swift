//
//  OrderDetailView.swift
//  PP
//
//  Created by Ly Kimheng on 8/6/26.
//

import SwiftUI

struct OrderDetailView: View {
    let order: OrderModel

    @EnvironmentObject private var orders: OrdersStore
    @EnvironmentObject private var user: UserStore
    @EnvironmentObject private var toast: ToastCenter

    @State private var showCancelAlert = false
    @State private var isCancelling = false
    @State private var cancelError: LocalizedStringResource?
    @State private var showPayment = false
    private var current: OrderModel {
        orders.latest(order)
    }

    var body: some View {
        ScrollView {
            VStack(spacing: Theme.Spacing.lg) {
                statusHeader
                deliveryPhoto
                paymentCard
                addressCard
                timeline
                itemsCard
                cancelSection
            }
            .padding(.horizontal, Theme.Spacing.lg)
            .padding(.vertical, Theme.Spacing.lg)
            .readableWidth()
        }
        .refreshable {
            await orders.load(userId: user.id)
            if orders.loadError == nil { cancelError = nil }
        }
        .background(Theme.background)
        .navigationTitle("Order #\(current.orderNumber)")
        .navigationBarTitleDisplayMode(.inline)
        .toolbar(.hidden, for: .tabBar)
        .task {
            // it may have been paid in the bank app since this screen last checked
            if current.awaitsOnlinePayment {
                _ = try? await orders.refreshPayment(for: current)
            }
        }
        .navigationDestination(isPresented: $showPayment) {
            PaymentView(
                order: current,
                onPaid: { _ in
                    showPayment = false
                    toast.show("Payment received. Thank you!")
                },
                onLater: { showPayment = false }
            )
        }
        .alert("Cancel this order?", isPresented: $showCancelAlert) {
            Button("Cancel order", role: .destructive, action: cancel)
            Button("Keep order", role: .cancel) {}
        } message: {
            Text("Order #\(current.orderNumber) will be cancelled and won't be delivered.")
        }
    }

    // MARK: - Header

    private var statusHeader: some View {
        VStack(alignment: .leading, spacing: Theme.Spacing.md) {
            HStack {
                VStack(alignment: .leading, spacing: 3) {
                    headline
                        .font(.system(size: 17, weight: .bold))
                        .foregroundStyle(Theme.textPrimary)
                    Text("Placed \(current.placedAt, format: Date.FormatStyle(date: .abbreviated, time: .shortened))")
                        .font(.system(size: 12))
                        .foregroundStyle(Theme.textSecondary)
                }
                Spacer()
                OrderStatusBadge(status: current.status, size: 12.5)
            }

            if current.isWaitingForNewDelivery {
                Text(current.delivery?.status == .failed
                     ? "The driver couldn't deliver your order this time. The shop will arrange a new delivery."
                     : "Your order is about to leave the shop.")
                    .font(.system(size: 13))
                    .foregroundStyle(Theme.textSecondary)
                    .fixedSize(horizontal: false, vertical: true)
            }

            if let coordinate = current.coordinate, !current.status.isTerminated {
                AppleMapView(coordinate: coordinate)
                    .frame(height: 150)
                    .clipShape(RoundedRectangle(cornerRadius: Theme.Radius.md, style: .continuous))
            }
        }
        .cardSurface(padding: Theme.Spacing.lg)
    }

    private var headline: Text {
        if current.isWaitingForNewDelivery { return Text("Not delivered yet") }
        if current.status == .inTransit, let driver = current.delivery?.driverName {
            return Text("On the way with \(driver)")
        }
        return Text(headlineText)
    }

    private var headlineText: LocalizedStringResource {
        switch current.status {
        case .pending:   return "Waiting for confirmation"
        case .confirmed: return "Confirmed"
        case .preparing: return "Being prepared"
        case .inTransit: return "On the way"
        case .delivered: return "Delivered"
        case .cancelled: return "Cancelled"
        case .rejected:  return "Rejected"
        }
    }

    private var terminationNote: LocalizedStringResource {
        current.status == .rejected ? "This order was rejected." : "This order was cancelled."
    }

    // MARK: - Photo

    @ViewBuilder
    private var deliveryPhoto: some View {
        if let photoURL = current.currentDelivery?.photoURL {
            SectionCard(title: "Delivery photo", icon: Icons.camera) {
                RemoteImage(urlString: photoURL)
                    .scaledToFit()
                    .frame(maxWidth: .infinity, minHeight: 180, maxHeight: 320)
                    .clipShape(RoundedRectangle(cornerRadius: Theme.Radius.md, style: .continuous))
                    .accessibilityLabel("Delivery photo")
            }
        }
    }

    // MARK: - Payment

    private var paymentCard: some View {
        SectionCard(title: "Payment", icon: Icons.card) {
            VStack(spacing: Theme.Spacing.md) {
                HStack(spacing: Theme.Spacing.md) {
                    PaymentMethodIcon(method: current.paymentMethod)

                    Text(current.paymentMethod.name)
                        .font(.system(size: 14, weight: .medium))
                        .foregroundStyle(Theme.textPrimary)

                    Spacer()

                    if current.paymentMethod.paysOnline || current.isPaid {
                        PaymentStatusBadge(status: current.paymentStatus)
                    }
                }

                if current.awaitsOnlinePayment {
                    Button("Pay Now · \(current.total.priceText)") { showPayment = true }
                        .buttonStyle(.primary)
                }
            }
        }
    }

    // MARK: - Address

    private var addressCard: some View {
        SectionCard(title: "Delivery Address", icon: Icons.location) {
            VStack(alignment: .leading, spacing: Theme.Spacing.sm) {
                (current.deliveryAddress.isBlank ? Text("No address recorded") : Text(current.deliveryAddress))
                    .font(.system(size: 14))
                    .foregroundStyle(current.deliveryAddress.isBlank ? Theme.textTertiary : Theme.textPrimary)

                Group {
                    if !current.contactPhone.isBlank {
                        Label(current.contactPhone, systemImage: Icons.phone)
                    }
                    if !current.deliveryNotes.isBlank {
                        Label(current.deliveryNotes, systemImage: Icons.edit)
                    }
                }
                .font(.system(size: 12.5))
                .foregroundStyle(Theme.textSecondary)
            }
            .fixedSize(horizontal: false, vertical: true)
            .frame(maxWidth: .infinity, alignment: .leading)
        }
    }

    // MARK: - Timeline

    private var timeline: some View {
        SectionCard(title: "Progress", icon: "point.topleft.down.to.point.bottomright.curvepath") {
            VStack(spacing: 0) {
                ForEach(Array(steps.enumerated()), id: \.offset) { index, step in
                    TimelineRow(
                        step: step,
                        isLast: index == steps.count - 1
                    )
                }
            }
        }
    }

    private struct Step {
        let title: Text
        let subtitle: Text
        let isDone: Bool
        let isCurrent: Bool
    }

    private var steps: [Step] {
        let status = current.status

        if status.isTerminated {
            return [
                Step(title: Text("Order placed"), subtitle: timeText(current.placedAt), isDone: true, isCurrent: false),
                Step(
                    title: Text(status.label),
                    subtitle: Text(terminationNote),
                    isDone: false,
                    isCurrent: true
                )
            ]
        }

        let all = OrderModel.OrderStatus.fulfilmentSteps
        let onTheWay = all.firstIndex(of: .inTransit) ?? 0
        let delivery = current.currentDelivery.flatMap { $0.isUnderWay ? $0 : nil }
        // a driver has it but hasn't left the shop yet
        let isBeingCollected = delivery?.status == .accepted
        let currentIndex = isBeingCollected ? onTheWay : all.firstIndex(of: status) ?? 0

        var steps = all.enumerated().map { index, step in
            let isDone = index < currentIndex || status == .delivered
            let isCurrent = index == currentIndex && !isDone && !isBeingCollected
            return Step(
                title: Text(step.label),
                subtitle: subtitle(of: step, isDone: isDone, isCurrent: isCurrent),
                isDone: isDone,
                isCurrent: isCurrent
            )
        }

        if let driver = delivery?.driverName, let acceptedAt = delivery?.acceptedAt {
            steps.insert(
                Step(
                    title: Text("Accepted by \(driver)"),
                    subtitle: timeText(acceptedAt),
                    isDone: !isBeingCollected,
                    isCurrent: isBeingCollected
                ),
                at: onTheWay
            )
        }
        return steps
    }

    private func subtitle(of step: OrderModel.OrderStatus, isDone: Bool, isCurrent: Bool) -> Text {
        guard isDone || isCurrent else { return Text("Upcoming") }

        let time: Date? = switch step {
        case .pending:   current.placedAt
        case .inTransit: current.delivery?.pickedUpAt
        case .delivered: current.delivery?.deliveredAt
        default:         nil
        }
        return time.map { timeText($0) } ?? Text(isDone ? "Done" : "In progress")
    }

    private func timeText(_ date: Date) -> Text {
        Text(date, format: Date.FormatStyle(date: .abbreviated, time: .shortened))
    }

    private struct TimelineRow: View {
        let step: Step
        let isLast: Bool

        var body: some View {
            HStack(alignment: .top, spacing: Theme.Spacing.md) {
                VStack(spacing: 0) {
                    ZStack {
                        Circle()
                            .fill(step.isDone ? Theme.brand : Theme.surfaceAlt)
                            .frame(width: 26, height: 26)
                            .overlay(
                                Circle().strokeBorder(step.isCurrent ? Theme.brand : .clear, lineWidth: 2)
                            )

                        if step.isDone {
                            Image(systemName: Icons.checkmark)
                                .font(.system(size: 11, weight: .bold))
                                .foregroundStyle(Theme.onBrand)
                        } else if step.isCurrent {
                            Circle().fill(Theme.brand).frame(width: 9, height: 9)
                        }
                    }

                    if !isLast {
                        Rectangle()
                            .fill(step.isDone ? Theme.brand : Theme.separator)
                            .frame(width: 2, height: 30)
                    }
                }

                VStack(alignment: .leading, spacing: 2) {
                    step.title
                        .font(.system(size: 14, weight: .semibold))
                        .foregroundStyle(step.isDone || step.isCurrent ? Theme.textPrimary : Theme.textTertiary)
                    step.subtitle
                        .font(.system(size: 11.5))
                        .foregroundStyle(Theme.textTertiary)
                }
                .padding(.top, 3)

                Spacer(minLength: 0)
            }
            .accessibilityElement(children: .combine)
        }
    }

    // MARK: - Items

    private var itemsCard: some View {
        SectionCard(title: "Items", icon: Icons.bag) {
            VStack(spacing: Theme.Spacing.md) {
                ForEach(current.items) { item in
                    HStack(spacing: Theme.Spacing.md) {
                        RemoteImage(urlString: item.plant.image)
                            .scaledToFill()
                            .frame(width: 56, height: 56)
                            .clipped()
                            .background(Theme.surfaceAlt)
                            .clipShape(RoundedRectangle(cornerRadius: Theme.Radius.sm, style: .continuous))

                        VStack(alignment: .leading, spacing: 2) {
                            Text(item.plant.name)
                                .font(.system(size: 14, weight: .semibold))
                                .foregroundStyle(Theme.textPrimary)
                            Text(verbatim: "\(item.plant.price.priceText) × \(item.quantity)")
                                .font(.system(size: 11.5))
                                .foregroundStyle(Theme.textTertiary)
                        }

                        Spacer()

                        Text(item.lineTotal.priceText)
                            .font(.system(size: 14, weight: .semibold))
                            .foregroundStyle(Theme.textPrimary)
                    }
                }

                Divider().overlay(Theme.separator)

                HStack {
                    Text("Total")
                        .font(.system(size: 15, weight: .bold))
                        .foregroundStyle(Theme.textPrimary)
                    Spacer()
                    Text(current.total.priceText)
                        .font(.system(size: 17, weight: .bold))
                        .foregroundStyle(Theme.brand)
                }
            }
        } accessory: {
            Text("^[\(current.itemCount) item](inflect: true)")
                .font(.system(size: 12))
                .foregroundStyle(Theme.textTertiary)
        }
    }

    // MARK: - Cancel

    @ViewBuilder
    private var cancelSection: some View {
        if current.canCancel {
            InlineError(message: cancelError)
            Button {
                showCancelAlert = true
            } label: {
                if isCancelling {
                    ProgressView().tint(Theme.danger)
                } else {
                    Text("Cancel order")
                }
            }
            .buttonStyle(SecondaryButtonStyle(tint: Theme.danger))
            .disabled(isCancelling)
        } else {
            Text(current.status.isTerminated ? terminationNote
                 : current.status.isCancellable ? "This order is already paid, so it can't be cancelled here. Contact us if you need to change it."
                 : "This order is already being processed and can no longer be cancelled.")
                .font(.system(size: 12))
                .foregroundStyle(Theme.textTertiary)
                .multilineTextAlignment(.center)
                .frame(maxWidth: .infinity)
        }
    }

    private func cancel() {
        isCancelling = true
        cancelError = nil

        Task {
            do {
                try await orders.cancel(current)
            } catch {
                cancelError = error.userMessage
                AppLog.network("cancel order", error)
            }
            isCancelling = false
        }
    }
}

#Preview {
    NavigationStack {
        OrderDetailView(order: OrderModel(
            apiId: 1, orderNumber: "PF-98234", placedAt: Date(), status: .preparing,
            items: [CartItem(plant: .preview, quantity: 2)],
            total: 63, deliveryAddress: "No. 42, St. 271, Phnom Penh"
        ))
        .environmentObject(OrdersStore())
        .environmentObject(UserStore())
        .environmentObject(ToastCenter())
    }
}
