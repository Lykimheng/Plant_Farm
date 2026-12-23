//
//  PlantCare.swift
//  PP
//
//  Created by Ly Kimheng on 23/12/26.
//

import Foundation

nonisolated enum WateringInterval: String, CaseIterable, Identifiable {
    case twiceDaily, daily, everyOtherDay, twiceWeekly, weekly, fortnightly, monthly

    var id: String { rawValue }

    var title: LocalizedStringResource {
        switch self {
        case .twiceDaily:    return "Twice a day"
        case .daily:         return "Every day"
        case .everyOtherDay: return "Every other day"
        case .twiceWeekly:   return "Twice a week"
        case .weekly:        return "Weekly"
        case .fortnightly:   return "Every two weeks"
        case .monthly:       return "Monthly"
        }
    }

    var label: String { title.string(in: Locale(identifier: "en")) }
}

nonisolated enum SunlightNeed: String, CaseIterable, Identifiable {
    case full, partial, shade, indirect

    var id: String { rawValue }

    var title: LocalizedStringResource {
        switch self {
        case .full:     return "Full sun"
        case .partial:  return "Partial sun"
        case .shade:    return "Shade"
        case .indirect: return "Bright indirect"
        }
    }

    var label: String { title.string(in: Locale(identifier: "en")) }
}
