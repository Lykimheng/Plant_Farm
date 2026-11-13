//
//  ChangePasswordView.swift
//  PP
//
//  Created by Ly Kimheng on 11/11/26.
//

import SwiftUI

struct ChangePasswordView: View {
    @EnvironmentObject private var user: UserStore
    @EnvironmentObject private var toast: ToastCenter
    @Environment(\.dismiss) private var dismiss

    @State private var code = ""
    @State private var newPassword = ""
    @State private var confirmPassword = ""
    @State private var validationMessage: LocalizedStringResource?
    @State private var codeSent = false

    private var message: LocalizedStringResource? {
        validationMessage ?? user.errorMessage
    }
    private var instructions: Text {
        codeSent
            ? Text("Enter the 6-digit code we emailed to \(user.email) and choose a new password.")
            : Text("We'll send a 6-digit code to \(user.email) to confirm it's you.")
    }

    var body: some View {
        ScrollView {
            VStack(spacing: Theme.Spacing.xl) {
                VStack(spacing: Theme.Spacing.sm) {
                    Image(systemName: "lock.rotation")
                        .font(.system(size: 40, weight: .light))
                        .foregroundStyle(Theme.brand)

                    instructions
                        .font(.system(size: 14))
                        .foregroundStyle(Theme.textSecondary)
                        .multilineTextAlignment(.center)
                        .fixedSize(horizontal: false, vertical: true)
                }
                .padding(.top, Theme.Spacing.lg)

                if codeSent {
                    NewPasswordFields(code: $code, newPassword: $newPassword, confirmPassword: $confirmPassword)

                    InlineError(message: message)

                    Button(action: submit) {
                        if user.isLoading {
                            ProgressView().tint(Theme.onBrand)
                        } else {
                            Text("Change password")
                        }
                    }
                    .buttonStyle(.primary)
                    .disabled(code.isBlank || newPassword.isEmpty || user.isLoading)

                    Button("Send a new code") {
                        code = ""
                        sendCode()
                    }
                    .font(.system(size: 13, weight: .medium))
                    .foregroundStyle(Theme.brand)
                    .disabled(user.isLoading)
                } else {
                    InlineError(message: message)

                    Button(action: sendCode) {
                        if user.isLoading {
                            ProgressView().tint(Theme.onBrand)
                        } else {
                            Text("Send code")
                        }
                    }
                    .buttonStyle(.primary)
                    .disabled(user.isLoading)
                }
            }
            .padding(.horizontal, Theme.Spacing.lg)
            .padding(.bottom, Theme.Spacing.xxl)
            .readableWidth(Theme.Layout.compact)
        }
        .scrollDismissesKeyboard(.interactively)
        .background(Theme.background)
        .navigationTitle("Change Password")
        .navigationBarTitleDisplayMode(.inline)
        .onAppear { user.errorMessage = nil }
        .onDisappear { user.errorMessage = nil }
    }

    private func sendCode() {
        validationMessage = nil

        Task {
            if await user.requestPasswordChangeCode() {
                withAnimation { codeSent = true }
            }
        }
    }

    private func submit() {
        validationMessage = NewPasswordFields.problem(code: code, newPassword: newPassword, confirmPassword: confirmPassword)
        guard validationMessage == nil else { return }

        Task {
            if await user.changePassword(code: code, newPassword: newPassword) {
                toast.show("Your password has been changed.", icon: Icons.checkmark)
                dismiss()
            }
        }
    }
}

#Preview {
    NavigationStack {
        ChangePasswordView()
            .environmentObject(UserStore())
            .environmentObject(ToastCenter())
    }
}
