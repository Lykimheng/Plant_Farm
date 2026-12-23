//
//  BannerCarousel.swift
//  PP
//
//  Created by Ly Kimheng on 22/1/26.
//

import SwiftUI

struct BannerCarousel: View {
    let banners: [BannerModel]

    private static let slideDuration: TimeInterval = 4
    // the artwork's own shape; its text runs to the edges, so it's never cropped
    private static let aspectRatio: CGFloat = 344 / 193

    @EnvironmentObject private var catalog: PlantsStore
    @Environment(\.horizontalSizeClass) private var horizontalSizeClass
    @Environment(\.verticalSizeClass) private var verticalSizeClass
    @State private var position: Int? = 0
    @State private var isVisible = false

    // side by side on wide screens, so the row fills the width without cropping
    private var columns: Int {
        let isWide = horizontalSizeClass == .regular || verticalSizeClass == .compact
        return isWide && banners.count != 1 ? 2 : 1
    }

    private var lastPosition: Int { max(banners.count - columns, 0) }

    var body: some View {
        ScrollView(.horizontal, showsIndicators: false) {
            HStack(spacing: Theme.Spacing.md) {
                ForEach(banners.indices, id: \.self) { index in
                    slide(banners[index])
                        .id(index)
                        .accessibilityLabel(
                            banners[index].description.isBlank
                            ? Text("Promotion \(index + 1) of \(banners.count)")
                            : Text(banners[index].description)
                        )
                }
            }
            .scrollTargetLayout()
        }
        .scrollTargetBehavior(.viewAligned(limitBehavior: .always))
        .scrollPosition(id: $position, anchor: .leading)
        .aspectRatio(Self.aspectRatio * CGFloat(columns), contentMode: .fit)
        .background {
            if banners.isEmpty {
                RoundedRectangle(cornerRadius: Theme.Radius.lg, style: .continuous).fill(Theme.surfaceAlt)
            }
        }
        .overlay(alignment: .bottom) {
            if columns == 1 && banners.count > 1 { indicator }
        }
        .onAppear { isVisible = true }
        .onDisappear { isVisible = false }
        .onChange(of: banners) { position = 0 }
        .task(id: isVisible ? lastPosition : 0) {
            guard isVisible, lastPosition > 0 else { return }
            // one wake-up per slide instead of fifty per second
            while !Task.isCancelled {
                try? await Task.sleep(for: .seconds(Self.slideDuration))
                guard !Task.isCancelled else { return }
                let current = position ?? 0
                withAnimation(.easeInOut(duration: 0.4)) {
                    position = current >= lastPosition ? 0 : current + 1
                }
            }
        }
    }

    @ViewBuilder
    private func slide(_ banner: BannerModel) -> some View {
        let image = RemoteImage(urlString: banner.image)
            .scaledToFill()
            .containerRelativeFrame(.horizontal, count: columns, spacing: Theme.Spacing.md)
            .frame(maxHeight: .infinity)
            .clipShape(RoundedRectangle(cornerRadius: Theme.Radius.lg, style: .continuous))

        if let plant = banner.plantId.flatMap(catalog.plant(withId:)) {
            NavigationLink(value: catalog.listing(for: plant)) { image }
                .buttonStyle(.plain)
        } else {
            image
        }
    }

    private var indicator: some View {
        HStack(spacing: 6) {
            ForEach(banners.indices, id: \.self) { index in
                Capsule()
                    .fill(Color.white.opacity(index == (position ?? 0) ? 1 : 0.45))
                    .frame(width: index == (position ?? 0) ? 22 : 7, height: 7)
                    .animation(.easeInOut(duration: 0.25), value: position)
            }
        }
        .padding(.horizontal, 10)
        .padding(.vertical, 6)
        .background(.ultraThinMaterial, in: Capsule())
        .padding(.bottom, Theme.Spacing.md)
        .accessibilityHidden(true)
    }
}

#Preview {
    BannerCarousel(banners: BannerModel.builtIn)
        .padding()
        .background(Theme.background)
        .environmentObject(PlantsStore())
}
