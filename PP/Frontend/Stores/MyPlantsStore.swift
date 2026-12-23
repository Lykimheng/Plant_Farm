//
//  MyPlantsStore.swift
//  PP
//
//  Created by Ly Kimheng on 12/8/26.
//

import SwiftUI
import Combine

@MainActor
final class MyPlantsStore: ObservableObject {
    @Published private(set) var plants: [MyPlantModel] = []
    @Published private(set) var isLoading = false
    @Published private(set) var errorMessage: LocalizedStringResource?
    @Published private(set) var loadError: LocalizedStringResource?

    private let client: APIClient
    private var loadedForUser: Int?

    init(client: APIClient = .shared) {
        self.client = client
    }

    var isEmpty: Bool { plants.isEmpty }
    var careLevel: Int {
        switch plants.count {
        case 0:      return 1
        case 1...3:  return 2
        case 4...7:  return 3
        case 8...12: return 4
        default:     return 5
        }
    }

    func clearLocally() {
        plants.removeAll()
        loadedForUser = nil
        loadError = nil
    }

    // MARK: - Server

    func loadIfNeeded(userId: Int) async {
        guard loadedForUser != userId else { return }
        await load(userId: userId)
    }

    func load(userId: Int) async {
        guard userId != 0 else { return }
        isLoading = true
        defer { isLoading = false }

        do {
            // in its own task: isLoading redraws the page, which would cancel a pull to refresh
            let response: MyPlantsResponse = try await Task { try await client.get(API.Path.myPlants) }.value
            plants = response.plants.map(\.myPlant)
            loadedForUser = userId
            errorMessage = nil
            loadError = nil
        } catch {
            loadError = error.userMessage
            AppLog.network("load my plants", error)
        }
    }

    @discardableResult
    func add(_ plant: MyPlantModel) async -> Bool {
        do {
            let response: AddMyPlantResponse = try await client.send(
                API.Path.myPlants,
                method: .post,
                body: AddMyPlantRequest(
                    image: plant.image,
                    name: plant.name,
                    species: plant.species,
                    careLevel: plant.careLevel.rawValue,
                    nextWatering: plant.nextWatering,
                    sunlight: plant.sunlight
                )
            )

            var stored = plant
            stored.apiId = response.plantId ?? 0
            plants.insert(stored, at: 0)
            errorMessage = nil
            return true
        } catch {
            errorMessage = error.userMessage
            AppLog.network("add my plant", error)
            return false
        }
    }

    func remove(_ plant: MyPlantModel) async {
        guard let index = plants.firstIndex(where: { $0.id == plant.id }) else { return }

        let removed = plants.remove(at: index)

        do {
            let _: StatusResponse = try await client.send(
                API.Path.myPlants,
                method: .delete,
                body: RemoveMyPlantRequest(plantId: plant.apiId)
            )
        } catch {
            plants.insert(removed, at: min(index, plants.count))
            errorMessage = error.userMessage
            AppLog.network("remove my plant", error)
        }
    }
}
