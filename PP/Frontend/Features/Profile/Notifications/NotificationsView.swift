//
//  NotificationsView.swift
//  PP
//
//  Created by Ly Kimheng on 26/12/25.
//

import SwiftUI

struct NotificationsView: View {
    @EnvironmentObject private var notifications: NotificationsStore
    @EnvironmentObject private var orders: OrdersStore
    @EnvironmentObject private var user: UserStore
    @Environment(\.dismiss) private var dismiss
    @State private var opened: NotificationModel?

    var body: some View {
        Group {
            if notifications.isLoading && notifications.isEmpty {
                SkeletonList(count: 4, height: 78)
                    .padding(Theme.Spacing.lg)
                    .frame(maxHeight: .infinity, alignment: .top)
            } else if notifications.isEmpty, let problem = notifications.loadError {
                EmptyStateView(
                    icon: "wifi.exclamationmark",
                    title: "Couldn't load your notifications",
                    message: problem,
                    actionTitle: "Try again",
                    action: { Task { await load() } }
                )
                .frame(maxHeight: .infinity)
            } else if notifications.isEmpty {
                EmptyStateView(
                    icon: Icons.notificationOff,
                    title: "No notifications yet",
                    message: "Updates about your orders will show up here."
                )
                .frame(maxHeight: .infinity)
            } else {
                ScrollView {
                    LazyVStack(spacing: Theme.Spacing.md) {
                        ForEach(notifications.notifications) { notification in
                            Button {
                                open(notification)
                            } label: {
                                NotificationCard(notification: notification)
                            }
                            .buttonStyle(.plain)
                        }
                    }
                    .padding(Theme.Spacing.lg)
                    .readableWidth()
                }
                .refreshable { await load() }
            }
        }
        .background(Theme.background)
        .navigationTitle("Notifications")
        .navigationBarTitleDisplayMode(.inline)
        .navigationDestination(item: $opened) { NotificationOrder(number: $0.orderNumber) }
        .toolbar {
            ToolbarItem(placement: .topBarLeading) {
                Button("Done") { dismiss() }
            }

            ToolbarItem(placement: .topBarTrailing) {
                Menu {
                    Button("Mark all as read", systemImage: Icons.checkmark) {
                        Task { await notifications.markAllAsRead() }
                    }
                    .disabled(notifications.unreadCount == 0)

                    Button("Clear all", systemImage: Icons.trash, role: .destructive) {
                        Task { await notifications.deleteAll() }
                    }
                } label: {
                    Image(systemName: "ellipsis.circle")
                }
                .disabled(notifications.isEmpty)
            }
        }
        .task { await load() }
    }

    // the orders too, so the one that gets tapped has its latest status
    private func load() async {
        async let ordersLoaded: Void = orders.load(userId: user.id)
        await notifications.load(userId: user.id)
        await ordersLoaded
    }

    private func open(_ notification: NotificationModel) {
        opened = notification
        Task { await notifications.markAsRead(notification) }
    }
}

private struct NotificationOrder: View {
    let number: String?

    @EnvironmentObject private var orders: OrdersStore

    var body: some View {
        if let number, let order = orders.order(withNumber: number) {
            OrderDetailView(order: order)
        } else {
            // still loading, or an older notification that doesn't say which order it is about
            MyOrdersView()
        }
    }
}

#Preview {
    NavigationStack {
        NotificationsView()
            .environmentObject(NotificationsStore())
            .environmentObject(OrdersStore())
            .environmentObject(UserStore())
    }
}
