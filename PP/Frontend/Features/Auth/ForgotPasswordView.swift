//
//  ForgotPasswordView.swift
//  PP
//
//  Created by Ly Kimheng on 27/12/25.
//

import SwiftUI

struct ForgotPasswordView: View {
    @EnvironmentObject private var user: UserStore
    @Environment(\.dismiss) private var dismiss

    @State private var email = ""
    @State private var code = ""
    @State private var newPassword = ""
    @State private var confirmPassword = ""
    @State private var validationMessage: LocalizedStringResource?
    @State private var codeSent = false
    @State private var didSucceed = false

    private var message: LocalizedStringResource? {
        validationMessage ?? user.errorMessage
    }
    private var instructions: Text {
        codeSent
            ? Text("Enter the 6-digit code we emailed to \(email.trimmed) and choose a new password.")
            : Text("Enter your email and we'll send you a code to reset your password.")
    }

    var body: some View {
        ScrollView {
            VStack(spacing: Theme.Spacing.xl) {
                VStack(spacing: Theme.Spacing.sm) {
                    Image(systemName: "lock.rotation")
                        .font(.system(size: 40, weight: .light))
                        .foregroundStyle(Theme.brand)

                    Text("Reset your password")
                        .font(.system(size: 21, weight: .bold))
                        .foregroundStyle(Theme.textPrimary)

                    instructions
                        .font(.system(size: 14))
                        .foregroundStyle(Theme.textSecondary)
                        .multilineTextAlignment(.center)
                }
                .padding(.top, Theme.Spacing.xl)

                if didSucceed {
                    Label("Password updated. You can sign in with it now.", systemImage: "checkmark.circle.fill")
                        .font(.system(size: 13.5, weight: .medium))
                        .foregroundStyle(Theme.success)
                        .frame(maxWidth: .infinity, alignment: .leading)
                        .cardSurface(padding: Theme.Spacing.md)
                } else if !codeSent {
                    AppTextField(
                        placeholder: "Email",
                        text: $email,
                        icon: Icons.mail,
                        kind: .email,
                        textContentType: .username,
                        submitLabel: .send
                    )

                    InlineError(message: message)

                    Button(action: sendCode) {
                        if user.isLoading {
                            ProgressView().tint(Theme.onBrand)
                        } else {
                            Text("Send code")
                        }
                    }
                    .buttonStyle(.primary)
                    .disabled(email.isBlank || user.isLoading)
                } else {
                    NewPasswordFields(code: $code, newPassword: $newPassword, confirmPassword: $confirmPassword)

                    InlineError(message: message)

                    Button(action: submit) {
                        if user.isLoading {
                            ProgressView().tint(Theme.onBrand)
                        } else {
                            Text("Reset password")
                        }
                    }
                    .buttonStyle(.primary)
                    .disabled(code.isBlank || newPassword.isEmpty || user.isLoading)

                    Button("Send a new code") {
                        code = ""
                        validationMessage = nil
                        user.errorMessage = nil
                        codeSent = false
                    }
                    .font(.system(size: 13, weight: .medium))
                    .foregroundStyle(Theme.brand)
                }
            }
            .padding(.horizontal, Theme.Spacing.lg)
            .padding(.bottom, Theme.Spacing.xxl)
            .readableWidth(Theme.Layout.compact)
        }
        .scrollDismissesKeyboard(.interactively)
        .background(Theme.background)
        .onAppear { user.errorMessage = nil }
        .onDisappear { user.errorMessage = nil }
    }

    private func sendCode() {
        validationMessage = nil

        guard email.looksLikeEmail else {
            validationMessage = "Enter a valid email address."
            return
        }

        Task {
            if await user.requestPasswordReset(email: email) {
                withAnimation { codeSent = true }
            }
        }
    }

    private func submit() {
        validationMessage = NewPasswordFields.problem(code: code, newPassword: newPassword, confirmPassword: confirmPassword)
        guard validationMessage == nil else { return }

        Task {
            if await user.resetPassword(email: email, code: code, newPassword: newPassword) {
                withAnimation { didSucceed = true }
                try? await Task.sleep(for: .seconds(1.4))
                dismiss()
            }
        }
    }
}

#Preview {
    ForgotPasswordView()
        .environmentObject(UserStore())
}
