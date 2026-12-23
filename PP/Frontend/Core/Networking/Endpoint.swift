//
//  Endpoint.swift
//  PP
//
//  Created by Ly Kimheng on 10/9/26.
//

import Foundation

enum HTTPMethod: String {
    case get = "GET"
    case post = "POST"
    case put = "PUT"
    case delete = "DELETE"
}

nonisolated enum API {
    static let baseURL: URL = {
        let override = UserDefaults.standard.string(forKey: "APIBaseURL")
            ?? ProcessInfo.processInfo.environment["API_BASE_URL"]

        if let override, let url = URL(string: override) {
            return url
        }
        #if targetEnvironment(simulator)
        return URL(string: "http://127.0.0.1:8001")!
        #else
        return URL(string: "http://MacBook-Pro-16inch.local:8001")!
        #endif
    }()

    static var apiURL: URL { baseURL.appendingPathComponent("api") }

    // MARK: - Paths

    enum Path {
        static let register = "register"
        static let login = "login"
        static let logout = "logout"
        static let currentUser = "user"
        static let forgotPassword = "forgot_password"
        static let resetPassword = "reset_password"
        static let changePasswordCode = "change_password_code"
        static let changePassword = "change_password"
        static let updateProfile = "update_profile"
        static let uploadAvatar = "upload_avatar"
        static let plants = "plants"
        static let banners = "banners"
        static let perks = "perks"
        static let reviews = "reviews"
        static func reportReview(_ id: Int) -> String { "reviews/\(id)/report" }
        static func blockReviewAuthor(_ id: Int) -> String { "reviews/\(id)/block" }
        static let blockedUsers = "blocked_users"
        static func blockedUser(_ id: Int) -> String { "blocked_users/\(id)" }
        static let myPlants = "my_plants"
        static let orders = "orders"
        static func cancelOrder(_ id: Int) -> String { "orders/\(id)/cancel" }
        static func startPayment(_ orderId: Int) -> String { "orders/\(orderId)/payments" }
        static func payment(_ orderId: Int) -> String { "orders/\(orderId)/payment" }
        static func cancelPayment(_ orderId: Int) -> String { "orders/\(orderId)/payment/cancel" }
        static let notifications = "notifications"
        static let pushDevice = "push_device"
    }

    // MARK: - Static assets served by the backend

    static func categoryIconURL(_ name: String) -> String {
        assetURL("categories", name)
    }

    static func bannerURL(_ name: String) -> String {
        assetURL("banners", name)
    }

    private static func assetURL(_ folder: String, _ name: String) -> String {
        baseURL
            .appendingPathComponent("uploads")
            .appendingPathComponent(folder)
            .appendingPathComponent("\(name).png")
            .absoluteString
    }
}

