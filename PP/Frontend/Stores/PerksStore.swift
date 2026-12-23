//
//  PerksStore.swift
//  PP
//
//  Created by Ly Kimheng on 23/12/26.
//

import SwiftUI
import Combine

@MainActor
final class PerksStore: ObservableObject {
    // stays empty if loading fails: better no cards than promises an admin has switched off
    @Published private(set) var perks: [PerkModel] = []

    private let client: APIClient
    private var hasLoaded = false

    init(client: APIClient = .shared) {
        self.client = client
    }

    func loadIfNeeded() async {
        guard !hasLoaded else { return }
        await load()
    }

    func load() async {
        do {
            let response: PerksResponse = try await client.get(API.Path.perks)
            perks = response.perks
            hasLoaded = true
        } catch {
            AppLog.network("load perks", error)
        }
    }
}
