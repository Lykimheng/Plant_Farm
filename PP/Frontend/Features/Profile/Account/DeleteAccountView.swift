//
//  DeleteAccountView.swift
//  PP
//
//  Created by Ly Kimheng on 11/11/26.
//

import SwiftUI

struct DeleteAccountView: View {
    @EnvironmentObject private var user: UserStore

    @State private var password = ""
    @State private var showConfirmation = false

    private static let losses: [(icon: String, text: LocalizedStringResource)] = [
        (Icons.user, "Your profile, photo and sign-in"),
        (Icons.bag, "Your orders and their payment records"),
        (Icons.leaf, "Your saved plants and reviews"),
        (Icons.notification, "Your notifications")
    ]

    var body: some View {
        ScrollView {
            VStack(spacing: Theme.Spacing.xl) {
                VStack(spacing: Theme.Spacing.sm) {
                    Image(systemName: Icons.warning)
                        .font(.system(size: 36, weight: .light))
                        .foregroundStyle(Theme.danger)

                    Text("Delete your account")
                        .font(.system(size: 21, weight: .bold))
                        .foregroundStyle(Theme.textPrimary)

                    Text("This removes your account from Plant Farm for good. It can't be undone.")
                        .font(.system(size: 14))
                        .foregroundStyle(Theme.textSecondary)
                        .multilineTextAlignment(.center)
                        .fixedSize(horizontal: false, vertical: true)
                }
                .padding(.top, Theme.Spacing.lg)

                SectionCard(title: "What gets deleted", icon: Icons.trash) {
                    VStack(alignment: .leading, spacing: Theme.Spacing.md) {
                        ForEach(Self.losses, id: \.icon) { loss in
                            Label {
                                Text(loss.text)
                                    .font(.system(size: 14))
                                    .foregroundStyle(Theme.textPrimary)
                            } icon: {
                                Image(systemName: loss.icon)
                                    .font(.system(size: 13))
                                    .foregroundStyle(Theme.textSecondary)
                                    .frame(width: 20)
                            }
                        }

                        Text("Orders still waiting for confirmation are cancelled. An order that's paid or on its way has to be delivered first.")
                            .font(.system(size: 12))
                            .foregroundStyle(Theme.textTertiary)
                            .fixedSize(horizontal: false, vertical: true)
                    }
                }

                VStack(alignment: .leading, spacing: Theme.Spacing.sm) {
                    Text("Enter your password to confirm")
                        .font(.system(size: 12, weight: .semibold))
                        .foregroundStyle(Theme.textSecondary)

                    AppTextField(
                        placeholder: "Password",
                        text: $password,
                        icon: Icons.lock,
                        kind: .secure,
                        textContentType: .password,
                        submitLabel: .done
                    )
                }

                InlineError(message: user.errorMessage)

                Button {
                    showConfirmation = true
                } label: {
                    if user.isLoading {
                        ProgressView().tint(Theme.onBrand)
                    } else {
                        Text("Delete my account")
                    }
                }
                .buttonStyle(PrimaryButtonStyle(tint: Theme.danger))
                .disabled(password.isEmpty || user.isLoading)
                .confirmationDialog(
                    "Delete your account permanently?",
                    isPresented: $showConfirmation,
                    titleVisibility: .visible
                ) {
                    Button("Delete account", role: .destructive) { delete() }
                    Button("Keep my account", role: .cancel) {}
                } message: {
                    Text("Your profile, orders, saved plants and reviews will be removed right away.")
                }
            }
            .padding(.horizontal, Theme.Spacing.lg)
            .padding(.bottom, Theme.Spacing.xxl)
            .readableWidth(Theme.Layout.compact)
        }
        .scrollDismissesKeyboard(.interactively)
        .background(Theme.background)
        .navigationTitle("Delete Account")
        .navigationBarTitleDisplayMode(.inline)
        .onAppear { user.errorMessage = nil }
        .onDisappear { user.errorMessage = nil }
    }

    private func delete() {
        Task { _ = await user.deleteAccount(password: password) }
    }
}

#Preview {
    NavigationStack {
        DeleteAccountView()
            .environmentObject(UserStore())
    }
}
