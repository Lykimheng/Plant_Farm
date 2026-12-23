//
//  BannersStore.swift
//  PP
//
//  Created by Ly Kimheng on 23/12/26.
//

import SwiftUI
import Combine

@MainActor
final class BannersStore: ObservableObject {
    @Published private(set) var banners: [BannerModel]?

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
            let response: BannersResponse = try await client.get(API.Path.banners)
            banners = response.banners
            hasLoaded = true
        } catch {
            if banners == nil { banners = BannerModel.builtIn }
            AppLog.network("load banners", error)
        }
    }
}
