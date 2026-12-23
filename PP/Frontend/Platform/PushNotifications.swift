//
//  PushNotifications.swift
//  PP
//
//  Created by Ly Kimheng on 23/12/26.
//

import SwiftUI
import UserNotifications
import Combine

/// Order news on the lock screen. This is the app delegate, because iOS gives
/// the phone's push token and the tapped notifications to nobody else.
@MainActor
final class PushNotifications: NSObject, ObservableObject {
    @Published private(set) var arrivals = 0
    @Published var tappedOrder: String?

    private struct Report: Equatable {
        let signIn: String
        let device: PushDeviceRequest?   // nil when notifications are off
    }

    private let client = APIClient.shared
    private var language = "en"
    private var asksPermission = false
    private var lastReport: Report?

    // Apple has a separate push server for builds that come straight from Xcode
    private static var environment: String {
        #if DEBUG
        return "sandbox"
        #else
        return "production"
        #endif
    }

    /// iOS shows its question only once, and it only comes up in a build that can get push notifications.
    func askAfterOrder() {
        asksPermission = true
        UIApplication.shared.registerForRemoteNotifications()
    }

    func update(language: String) async {
        self.language = language

        switch await UNUserNotificationCenter.current().notificationSettings().authorizationStatus {
        case .authorized: UIApplication.shared.registerForRemoteNotifications()
        case .denied:     await report(nil)
        default:          break
        }
    }

    /// The server forgets this phone when it signs out. Telling iOS too covers signing out while offline.
    func signOut() {
        tappedOrder = nil
        UIApplication.shared.unregisterForRemoteNotifications()
        UNUserNotificationCenter.current().removeAllDeliveredNotifications()
    }

    private func register(_ token: String) async {
        let center = UNUserNotificationCenter.current()
        if asksPermission {
            asksPermission = false
            _ = try? await center.requestAuthorization(options: [.alert, .sound])
        }

        guard await center.notificationSettings().authorizationStatus == .authorized else { return }
        await report(PushDeviceRequest(token: token, environment: Self.environment, language: language))
    }

    private func report(_ device: PushDeviceRequest?) async {
        guard let signIn = AuthToken.current else { return }
        let report = Report(signIn: signIn, device: device)
        guard report != lastReport else { return }

        do {
            if let device {
                let _: StatusResponse = try await client.send(API.Path.pushDevice, method: .put, body: device)
            } else {
                let _: StatusResponse = try await client.send(API.Path.pushDevice, method: .delete)
            }
            lastReport = report
        } catch {
            AppLog.network("update push notifications", error)
        }
    }
}

// MARK: - UIApplicationDelegate

extension PushNotifications: UIApplicationDelegate {
    func application(
        _ application: UIApplication,
        didFinishLaunchingWithOptions launchOptions: [UIApplication.LaunchOptionsKey: Any]? = nil
    ) -> Bool {
        // set this early, or the tap that opened the app is lost
        UNUserNotificationCenter.current().delegate = self
        return true
    }

    func application(_ application: UIApplication, didRegisterForRemoteNotificationsWithDeviceToken deviceToken: Data) {
        let token = deviceToken.map { String(format: "%02x", $0) }.joined()
        Task { await register(token) }
    }

    func application(_ application: UIApplication, didFailToRegisterForRemoteNotificationsWithError error: Error) {
        asksPermission = false
        AppLog.warning("Push notifications aren't available: \(error.localizedDescription)")
    }
}

// MARK: - UNUserNotificationCenterDelegate

extension PushNotifications: UNUserNotificationCenterDelegate {
    func userNotificationCenter(
        _ center: UNUserNotificationCenter,
        willPresent notification: UNNotification
    ) async -> UNNotificationPresentationOptions {
        arrivals += 1

        // the customer is still looking at the order they just placed
        let type = notification.request.content.userInfo["type"] as? String
        return type == NotificationModel.NotificationType.orderPlaced.rawValue ? [] : [.banner, .list, .sound]
    }

    func userNotificationCenter(_ center: UNUserNotificationCenter, didReceive response: UNNotificationResponse) async {
        tappedOrder = response.notification.request.content.userInfo["order_number"] as? String
    }
}
