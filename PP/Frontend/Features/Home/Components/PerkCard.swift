//
//  PerkCard.swift
//  PP
//
//  Created by Ly Kimheng on 12/8/26.
//

import SwiftUI

struct PerkCard: View {
    let perk: PerkModel

    @Environment(\.locale) private var locale

    var body: some View {
        HStack(spacing: Theme.Spacing.lg) {
            Image(systemName: perk.icon)
                .font(.system(size: 18, weight: .semibold))
                .foregroundStyle(Theme.brand)
                .frame(width: 44, height: 44)
                .background(Theme.brandTint, in: RoundedRectangle(cornerRadius: Theme.Radius.sm, style: .continuous))
                .accessibilityHidden(true)

            VStack(alignment: .leading, spacing: 3) {
                Text(perk.title(in: locale))
                    .font(.system(size: 15, weight: .bold))
                    .foregroundStyle(Theme.textPrimary)
                Text(perk.subtitle(in: locale))
                    .font(.system(size: 12.5))
                    .foregroundStyle(Theme.textSecondary)
                    .fixedSize(horizontal: false, vertical: true)
            }

            Spacer(minLength: 0)
        }
        .cardSurface(padding: Theme.Spacing.md)
        .accessibilityElement(children: .combine)
    }
}

#Preview {
    VStack(spacing: 12) {
        PerkCard(perk: PerkModel(
            id: 1, icon: Icons.verified,
            title: "Membership", titleKm: "សមាជិកភាព",
            subtitle: "20% off every purchase.", subtitleKm: nil
        ))
        PerkCard(perk: PerkModel(
            id: 2, icon: Icons.truck,
            title: "Free delivery", titleKm: nil,
            subtitle: "On any address within 3 km.", subtitleKm: nil
        ))
    }
    .padding()
    .background(Theme.background)
}
