//
//  ReportReviewSheet.swift
//  PP
//
//  Created by Ly Kimheng on 11/11/26.
//

import SwiftUI

struct ReportReviewSheet: View {
    let review: ReviewModel
    @ObservedObject var store: ReviewsStore
    var onReported: () -> Void

    @Environment(\.dismiss) private var dismiss

    @State private var reason: ReviewReportReason?

    var body: some View {
        NavigationStack {
            ScrollView {
                VStack(alignment: .leading, spacing: Theme.Spacing.lg) {
                    Text("What's wrong with this review by \(review.authorName)? We look at every report within 24 hours, and you won't see the review again.")
                        .font(.system(size: 13.5))
                        .foregroundStyle(Theme.textSecondary)
                        .fixedSize(horizontal: false, vertical: true)

                    VStack(spacing: 0) {
                        ForEach(ReviewReportReason.allCases) { option in
                            reasonRow(option)

                            if option != ReviewReportReason.allCases.last {
                                Divider().overlay(Theme.separator).padding(.leading, Theme.Spacing.lg)
                            }
                        }
                    }
                    .cardBackground()

                    InlineError(message: store.errorMessage)

                    Button(action: submit) {
                        if store.isSubmitting {
                            ProgressView().tint(Theme.onBrand)
                        } else {
                            Text("Send report")
                        }
                    }
                    .buttonStyle(.primary)
                    .disabled(reason == nil || store.isSubmitting)
                }
                .padding(Theme.Spacing.lg)
            }
            .background(Theme.background)
            .navigationTitle("Report review")
            .navigationBarTitleDisplayMode(.inline)
            .toolbar {
                ToolbarItem(placement: .topBarLeading) {
                    Button("Cancel") { dismiss() }
                        .disabled(store.isSubmitting)
                }
            }
            .onAppear { store.errorMessage = nil }
        }
    }

    private func reasonRow(_ option: ReviewReportReason) -> some View {
        Button {
            reason = option
        } label: {
            HStack(spacing: Theme.Spacing.md) {
                Text(option.title)
                    .font(.system(size: 15))
                    .foregroundStyle(Theme.textPrimary)
                Spacer()
                Image(systemName: reason == option ? "checkmark.circle.fill" : "circle")
                    .font(.system(size: 18))
                    .foregroundStyle(reason == option ? Theme.brand : Theme.textTertiary)
            }
            .padding(.horizontal, Theme.Spacing.lg)
            .frame(height: 52)
            .contentShape(Rectangle())
        }
        .buttonStyle(.plain)
        .accessibilityAddTraits(reason == option ? [.isButton, .isSelected] : .isButton)
    }

    private func submit() {
        guard let reason else { return }

        Task {
            if await store.report(review, reason: reason) {
                dismiss()
                onReported()
            }
        }
    }
}
