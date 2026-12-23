//
//  PlantModel.swift
//  PP
//
//  Created by Ly Kimheng on 14/5/26.
//

import Foundation

nonisolated struct PlantModel: Identifiable, Hashable {
    let id: Int
    let image: String
    let name: String
    let type: String
    let typePlant: String
    var price: Double
    let description: String
    let rating: Double
    let counting: Int
    var watering: WateringInterval?
    var sunlight: SunlightNeed?
    var careLevel: MyPlantModel.CareLevel?
    var wateringTip: String?
    var inStock = true

    var category: PlantCategory { PlantCategory(apiValue: typePlant) }
}

// MARK: - Preview sample (SwiftUI previews only, never shipped data)
nonisolated extension PlantModel {
    static let preview = PlantModel(
        id: 0, image: "", name: "Golden Barrel Cactus", type: "Indoor Plant",
        typePlant: "indoorPlant", price: 25.00,
        description: "Adapted to arid environments, this slow-growing cactus asks for little more than a bright windowsill and a drink every few weeks.",
        rating: 4.6, counting: 39,
        watering: .fortnightly, sunlight: .full, careLevel: .easy,
        wateringTip: "Let the soil dry out completely between waterings."
    )
}
