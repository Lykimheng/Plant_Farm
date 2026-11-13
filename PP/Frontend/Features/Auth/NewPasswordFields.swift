//
//  NewPasswordFields.swift
//  PP
//
//  Created by Ly Kimheng on 11/11/26.
//

import SwiftUI

struct NewPasswordFields: View {
    @Binding var code: String
    @Binding var newPassword: String
    @Binding var confirmPassword: String

    static let minimumPasswordLength = 6
    static let codeLength = 6

    var body: some View {
        VStack(spacing: Theme.Spacing.md) {
            AppTextField(
                placeholder: "6-digit code",
                text: $code,
                icon: "number",
                kind: .number,
                textContentType: .oneTimeCode
            )
            AppTextField(
                placeholder: "New password",
                text: $newPassword,
                icon: Icons.lock,
                kind: .secure,
                textContentType: .newPassword
            )
            AppTextField(
                placeholder: "Confirm new password",
                text: $confirmPassword,
                icon: Icons.lock,
                kind: .secure,
                textContentType: .newPassword,
                submitLabel: .go
            )
        }
    }

    static func problem(code: String, newPassword: String, confirmPassword: String) -> LocalizedStringResource? {
        guard code.trimmed.count == codeLength, code.trimmed.allSatisfy(\.isNumber) else {
            return "Enter the 6-digit code from the email."
        }
        guard newPassword.count >= minimumPasswordLength else {
            return "Use at least \(minimumPasswordLength) characters."
        }
        guard newPassword == confirmPassword else {
            return "The passwords don't match."
        }
        return nil
    }
}
