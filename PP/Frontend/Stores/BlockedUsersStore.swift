//
//  BlockedUsersStore.swift
//  PP
//
//  Created by Ly Kimheng on 11/11/26.
//

import SwiftUI
import Combine

@MainActor
final class BlockedUsersStore: ObservableObject {
    @Published private(set) var users: [BlockedUser] = []
    @Published private(set) var isLoading = false
    @Published private(set) var unblockingID: Int?
    @Published var errorMessage: LocalizedStringResource?

    private let client: APIClient

    init(client: APIClient = .shared) {
        self.client = client
    }

    func load() async {
        isLoading = true
        defer { isLoading = false }

        do {
            // in its own task: isLoading redraws the page, which would cancel a pull to refresh
            let response: BlockedUsersResponse = try await Task { try await client.get(API.Path.blockedUsers) }.value
            users = response.users
            errorMessage = nil
        } catch {
            errorMessage = error.userMessage
            AppLog.network("load blocked users", error)
        }
    }

    func unblock(_ user: BlockedUser) async {
        unblockingID = user.id
        defer { unblockingID = nil }

        do {
            let _: StatusResponse = try await client.send(API.Path.blockedUser(user.id), method: .delete)
            users.removeAll { $0.id == user.id }
            errorMessage = nil
        } catch {
            errorMessage = error.userMessage
            AppLog.network("unblock user", error)
        }
    }
}
