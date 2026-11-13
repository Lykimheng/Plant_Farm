//
//  BlockedUsersView.swift
//  PP
//
//  Created by Ly Kimheng on 11/11/26.
//

import SwiftUI

struct BlockedUsersView: View {
    @StateObject private var store = BlockedUsersStore()

    var body: some View {
        ScrollView {
            VStack(spacing: Theme.Spacing.lg) {
                InlineError(message: store.errorMessage)

                if store.users.isEmpty {
                    if store.isLoading {
                        LoadingStateView()
                    } else if store.errorMessage == nil {
                        EmptyStateView(
                            icon: Icons.blocked,
                            title: "No blocked users",
                            message: "To block someone, open the menu on one of their reviews. Their reviews are then hidden from you."
                        )
                    }
                } else {
                    VStack(spacing: 0) {
                        ForEach(store.users) { user in
                            row(user)

                            if user != store.users.last {
                                SettingsDivider()
                            }
                        }
                    }
                    .cardBackground()

                    Text("You don't see reviews from people you've blocked. They aren't told.")
                        .font(.system(size: 12))
                        .foregroundStyle(Theme.textTertiary)
                        .frame(maxWidth: .infinity, alignment: .leading)
                        .padding(.horizontal, Theme.Spacing.xs)
                }
            }
            .padding(Theme.Spacing.lg)
            .readableWidth()
        }
        .background(Theme.background)
        .navigationTitle("Blocked Users")
        .navigationBarTitleDisplayMode(.inline)
        .task { await store.load() }
        .refreshable { await store.load() }
    }

    private func row(_ user: BlockedUser) -> some View {
        HStack(spacing: Theme.Spacing.md) {
            UserAvatarView(avatarURL: user.avatar, size: 36)

            Text(user.name)
                .font(.system(size: 15))
                .foregroundStyle(Theme.textPrimary)
                .lineLimit(1)

            Spacer(minLength: Theme.Spacing.sm)

            Button {
                Task { await store.unblock(user) }
            } label: {
                if store.unblockingID == user.id {
                    ProgressView()
                } else {
                    Text("Unblock")
                        .font(.system(size: 13, weight: .semibold))
                        .foregroundStyle(Theme.brand)
                        .padding(.horizontal, Theme.Spacing.md)
                        .frame(height: 32)
                        .background(Theme.brandTint, in: Capsule())
                }
            }
            .buttonStyle(.pressable)
            .disabled(store.unblockingID != nil)
        }
        .padding(.horizontal, Theme.Spacing.lg)
        .frame(height: 60)
    }
}

#Preview {
    NavigationStack { BlockedUsersView() }
}
