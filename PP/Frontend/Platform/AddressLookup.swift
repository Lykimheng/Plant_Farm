//
//  AddressLookup.swift
//  PP
//
//  Created by Ly Kimheng on 23/12/26.
//

import MapKit

@MainActor
enum AddressLookup {
    private struct Street: Sendable {
        let name: String
        let location: CLLocation
    }

    private static let cambodia = MKCoordinateRegion(
        center: CLLocationCoordinate2D(latitude: 12.6, longitude: 105),
        span: MKCoordinateSpan(latitudeDelta: 5, longitudeDelta: 6)
    )

    private static let centralPhnomPenh = CLLocation(latitude: 11.562, longitude: 104.916)
    private static let partsOfPhnomPenh = [(11.60, 104.855), (11.60, 104.935), (11.51, 104.855), (11.51, 104.935)].map {
        MKCoordinateRegion(
            center: CLLocationCoordinate2D(latitude: $0.0, longitude: $0.1),
            span: MKCoordinateSpan(latitudeDelta: 0.09, longitudeDelta: 0.08)
        )
    }

    // streets only: the middle of a town or district would send the driver to the wrong place
    private static let streetsOnly = MKAddressFilter(
        excluding: [.country, .administrativeArea, .subAdministrativeArea, .locality, .subLocality, .postalCode]
    )

    static func places(for address: String) async -> [CLLocationCoordinate2D] {
        let address = address.withPlainDigits.lowercased()
        let numbered = numberedStreet(in: address)

        let streets: [Street]
        if let numbered, ["phnom penh", "ភ្នំពេញ"].contains(where: address.contains) {
            streets = await searchPhnomPenh(for: numbered.number)
        } else {
            streets = await search(numbered.map { String(address[$0.start...]) } ?? address, in: cambodia)
        }

        var places: [CLLocation] = []
        for street in streets.sorted(by: { distanceFromCentre($0) < distanceFromCentre($1) }) {
            let hasSameNumber = numbered.map { words(of: street.name).contains($0.number) } ?? false
            guard hasSameNumber || isNamed(street.name, in: address) else { continue }
            guard places.allSatisfy({ $0.distance(from: street.location) > 1000 }) else { continue }
            places.append(street.location)
        }
        return places.map(\.coordinate)
    }

    // Apple Maps answers with one street per search, but the same number often exists in several parts of the city
    private static func searchPhnomPenh(for number: String) async -> [Street] {
        await withTaskGroup(of: [Street].self) { group in
            for part in partsOfPhnomPenh {
                group.addTask { await search("street \(number), phnom penh", in: part) }
            }
            return await group.reduce(into: []) { $0 += $1 }
        }
    }

    private static func distanceFromCentre(_ street: Street) -> CLLocationDistance {
        street.location.distance(from: centralPhnomPenh)
    }

    private static func search(_ query: String, in region: MKCoordinateRegion) async -> [Street] {
        let request = MKLocalSearch.Request()
        request.naturalLanguageQuery = query
        request.region = region
        request.regionPriority = .required
        request.resultTypes = .address
        request.addressFilter = streetsOnly

        let search = MKLocalSearch(request: request)
        let timeout = Task {
            try await Task.sleep(for: .seconds(3))
            search.cancel()
        }
        defer { timeout.cancel() }

        let results = try? await search.start().mapItems
        return (results ?? [])
            .filter { $0.addressRepresentations?.region == .cambodia }
            .map { Street(name: ($0.name ?? "").withPlainDigits.lowercased(), location: $0.location) }
    }

    // Apple Maps answers with the closest name it knows, so "Central Market" becomes Central Park Boulevard
    private static func isNamed(_ street: String, in address: String) -> Bool {
        let name = words(of: String(street.prefix { $0 != "(" }))
            .subtracting(["samdech", "preah", "federation", "street", "st", "road", "boulevard", "avenue", "highway", "roundabout"])
            .filter { Int($0) == nil }
        return !name.isEmpty && name.isSubset(of: words(of: address))
    }

    private static func numberedStreet(in address: String) -> (start: String.Index, number: String)? {
        let match = address.firstMatch(of: #/(?:\b(?:st|str|street|road|rd)|ផ្លូវ(?:លេខ)?)[^\d\p{L}]*(\d+[a-z]*)/#)
            ?? address.firstMatch(of: #/(\d+[a-z]*)\s+(?:st|str|street|road|rd)\b/#)
        return match.map { ($0.range.lowerBound, String($0.1)) }
    }

    private static func words(of text: String) -> Set<String> {
        Set(text.split { !$0.isLetter && !$0.isNumber }.map(String.init))
    }
}
