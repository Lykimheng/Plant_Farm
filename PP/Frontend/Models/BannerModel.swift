//
//  BannerModel.swift
//  PP
//
//  Created by Ly Kimheng on 23/12/26.
//

import Foundation

nonisolated struct BannerModel: Decodable, Identifiable, Hashable {
    let id: Int
    let image: String
    let description: String
    let plantId: Int?

    enum CodingKeys: String, CodingKey {
        case id, image, description
        case plantId = "plant_id"
    }
}

nonisolated extension BannerModel {
    static let builtIn = (1...4).map {
        BannerModel(id: $0, image: API.bannerURL("photo\($0)"), description: "", plantId: nil)
    }
}
