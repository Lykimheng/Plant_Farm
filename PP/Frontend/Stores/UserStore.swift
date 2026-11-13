//
//  UserStore.swift
//  PP
//
//  Created by Ly Kimheng on 12/8/26.
//

import SwiftUI
import Combine

@MainActor
final class UserStore: ObservableObject {
    @Published private(set) var id: Int = 0
    @Published private(set) var name: String = "Guest"
    @Published private(set) var email: String = ""
    @Published private(set) var location: String = ""
    @Published private(set) var avatarURL: String = ""
    @Published private(set) var isLoggedIn: Bool = false
    @Published private(set) var isLoading: Bool = false
    @Published var errorMessage: LocalizedStringResource?
    @Published var didDeleteAccount = false

    private let client: APIClient
    private var sessionExpiry: AnyCancellable?

    init(client: APIClient = .shared) {
        self.client = client
        sessionExpiry = NotificationCenter.default.publisher(for: .sessionExpired)
            .receive(on: DispatchQueue.main)
            .sink { [weak self] _ in
                self?.endSession()
                self?.errorMessage = APIError.sessionExpired.message
            }
    }

    // MARK: - Auth

    @discardableResult
    func login(email: String, password: String) async -> Bool {
        await authenticate {
            try await self.client.send(
                API.Path.login,
                method: .post,
                body: LoginRequest(email: email.trimmed, password: password)
            )
        }
    }

    @discardableResult
    func register(name: String, email: String, password: String, location: String) async -> Bool {
        await authenticate {
            try await self.client.send(
                API.Path.register,
                method: .post,
                body: RegisterRequest(
                    name: name.trimmed,
                    email: email.trimmed,
                    password: password,
                    location: location
                )
            )
        }
    }
    
    func restoreSession() async {
        guard !isLoggedIn, AuthToken.current != nil else { return }

        do {
            let response: UserResponse = try await client.get(API.Path.currentUser)
            if let user = response.user, !isLoggedIn { apply(user) }
        } catch {
            AppLog.network("restore session", error)
        }
    }

    func requestPasswordReset(email: String) async -> Bool {
        await submit {
            try await self.client.send(
                API.Path.forgotPassword,
                method: .post,
                body: ForgotPasswordRequest(email: email.trimmed)
            )
        }
    }

    func resetPassword(email: String, code: String, newPassword: String) async -> Bool {
        await submit {
            try await self.client.send(
                API.Path.resetPassword,
                method: .post,
                body: ResetPasswordRequest(email: email.trimmed, code: code.trimmed, password: newPassword)
            )
        }
    }

    func requestPasswordChangeCode() async -> Bool {
        await submit {
            try await self.client.send(API.Path.changePasswordCode, method: .post)
        }
    }

    func changePassword(code: String, newPassword: String) async -> Bool {
        await submit {
            try await self.client.send(
                API.Path.changePassword,
                method: .post,
                body: ChangePasswordRequest(code: code.trimmed, password: newPassword)
            )
        }
    }

    func deleteAccount(password: String) async -> Bool {
        let deleted = await submit {
            try await self.client.send(
                API.Path.currentUser,
                method: .delete,
                body: DeleteAccountRequest(password: password)
            )
        }
        guard deleted else { return false }

        AuthToken.clear()
        endSession()
        didDeleteAccount = true
        return true
    }

    func logout() {
        if let token = AuthToken.current {
            AuthToken.clear()
            Task { await client.revoke(token: token) }
        }
        endSession()
    }

    private func endSession() {
        id = 0
        name = "Guest"
        email = ""
        location = ""
        avatarURL = ""
        isLoggedIn = false
        errorMessage = nil
    }

    // MARK: - Profile

    func updateProfile(name newName: String) async -> Bool {
        let trimmed = newName.trimmed
        guard !trimmed.isEmpty else {
            errorMessage = "Name can't be empty."
            return false
        }

        isLoading = true
        errorMessage = nil
        defer { isLoading = false }

        do {
            let _: StatusResponse = try await client.send(
                API.Path.updateProfile,
                method: .put,
                body: UpdateProfileRequest(name: trimmed)
            )
            name = trimmed
            return true
        } catch {
            errorMessage = error.userMessage
            return false
        }
    }

    func uploadAvatar(_ image: UIImage) async -> Bool {
        guard let data = image.resized(maxDimension: 800).jpegData(compressionQuality: 0.7) else {
            errorMessage = "That image couldn't be prepared for upload."
            return false
        }

        isLoading = true
        errorMessage = nil
        defer { isLoading = false }

        do {
            let response: AvatarResponse = try await client.send(
                API.Path.uploadAvatar,
                method: .post,
                body: UploadAvatarRequest(imageBase64: data.base64EncodedString())
            )
            if let url = response.avatarURL { avatarURL = url }
            return true
        } catch {
            errorMessage = error.userMessage
            return false
        }
    }

    // MARK: - Helpers

    private func authenticate(_ request: () async throws -> UserResponse) async -> Bool {
        isLoading = true
        errorMessage = nil
        defer { isLoading = false }

        do {
            let response = try await request()
            guard let user = response.user, let token = response.token else {
                errorMessage = response.message.map { .dynamic($0) } ?? "Something went wrong. Please try again."
                return false
            }
            AuthToken.save(token)
            apply(user)
            return true
        } catch {
            errorMessage = error.userMessage
            return false
        }
    }

    private func submit(_ request: () async throws -> StatusResponse) async -> Bool {
        isLoading = true
        errorMessage = nil
        defer { isLoading = false }

        do {
            _ = try await request()
            return true
        } catch {
            errorMessage = error.userMessage
            return false
        }
    }

    private func apply(_ user: UserDTO) {
        id = user.id
        name = user.name
        email = user.email
        location = user.location
        avatarURL = user.avatar ?? ""
        isLoggedIn = true
        errorMessage = nil
    }
}
