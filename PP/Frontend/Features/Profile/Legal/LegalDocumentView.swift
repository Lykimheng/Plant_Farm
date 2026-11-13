//
//  LegalDocumentView.swift
//  PP
//
//  Created by Ly Kimheng on 11/11/26.
//

import SwiftUI

struct LegalDocumentView: View {
    let document: LegalDocument
    var isModal: Bool = false

    @Environment(\.dismiss) private var dismiss

    var body: some View {
        ScrollView {
            VStack(alignment: .leading, spacing: Theme.Spacing.lg) {
                banner

                Text(document.intro)
                    .font(.system(size: 14))
                    .foregroundStyle(Theme.textSecondary)
                    .lineSpacing(3)
                    .fixedSize(horizontal: false, vertical: true)

                ForEach(document.sections) { section in
                    VStack(alignment: .leading, spacing: Theme.Spacing.sm) {
                        Text(section.heading)
                            .font(.system(size: 15, weight: .bold))
                            .foregroundStyle(Theme.textPrimary)

                        Text(section.body)
                            .font(.system(size: 13.5))
                            .foregroundStyle(Theme.textSecondary)
                            .lineSpacing(3)
                            .fixedSize(horizontal: false, vertical: true)
                    }
                    .frame(maxWidth: .infinity, alignment: .leading)
                    .cardSurface(padding: Theme.Spacing.lg)
                }
            }
            .padding(Theme.Spacing.lg)
            .readableWidth()
        }
        .background(Theme.background)
        .navigationTitle(Text(document.title))
        .navigationBarTitleDisplayMode(.inline)
        .toolbar {
            if isModal {
                ToolbarItem(placement: .topBarLeading) {
                    Button("Done") { dismiss() }
                }
            }
        }
    }

    private var banner: some View {
        VStack(spacing: Theme.Spacing.sm) {
            Image(systemName: document.icon)
                .font(.system(size: 30, weight: .light))
                .foregroundStyle(Theme.brand)

            Text(document.title)
                .font(.system(size: 19, weight: .bold))
                .foregroundStyle(Theme.textPrimary)

            Text("Last updated \(LegalDocument.lastUpdated, format: .dateTime.day().month(.wide).year())")
                .font(.system(size: 13))
                .foregroundStyle(Theme.textSecondary)
        }
        .frame(maxWidth: .infinity)
        .padding(Theme.Spacing.xl)
        .background(Theme.sectionWash, in: RoundedRectangle(cornerRadius: Theme.Radius.lg, style: .continuous))
    }
}

#Preview {
    NavigationStack { LegalDocumentView(document: .privacyPolicy) }
}
