//
//  PerkModel.swift
//  PP
//
//  Created by Ly Kimheng on 23/12/26.
//

import Foundation

nonisolated struct PerkModel: Decodable, Identifiable, Hashable {
    let id: Int
    let icon: String
    let title: String
    let titleKm: String?
    let subtitle: String
    let subtitleKm: String?

    enum CodingKeys: String, CodingKey {
        case id, icon, title, subtitle
        case titleKm = "title_km"
        case subtitleKm = "subtitle_km"
    }

    func title(in locale: Locale) -> String { pick(titleKm, over: title, in: locale) }
    func subtitle(in locale: Locale) -> String { pick(subtitleKm, over: subtitle, in: locale) }

    private func pick(_ khmer: String?, over english: String, in locale: Locale) -> String {
        guard locale.language.languageCode == .khmer, let khmer, !khmer.isBlank else { return english }
        return khmer
    }
}
