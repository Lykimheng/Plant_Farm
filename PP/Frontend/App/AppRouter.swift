//
//  AppRouter.swift
//  PP
//
//  Created by Ly Kimheng on 7/8/26.
//

import SwiftUI
import Combine

enum AppTab: Hashable, CaseIterable {
    case home, cart, scan, myPlants, profile

    var title: LocalizedStringResource {
        switch self {
        case .home:     return "Home"
        case .cart:     return "Cart"
        case .scan:     return "Scan"
        case .myPlants: return "My Plants"
        case .profile:  return "Profile"
        }
    }

    var icon: String {
        switch self {
        case .home:     return Icons.home
        case .cart:     return Icons.cart
        case .scan:     return Icons.scan
        case .myPlants: return Icons.myPlants
        case .profile:  return Icons.profile
        }
    }
}

enum CartRoute: Hashable {
    case checkout
    case payment(OrderModel)
    case orderPlaced(OrderModel)
    case orderDetail(OrderModel)
}

@MainActor
final class AppRouter: ObservableObject {
    @Published var selectedTab: AppTab = .home
    @Published var cartPath: [CartRoute] = []
    
    func returnToShop() {
        cartPath.removeAll()
        selectedTab = .home
    }

    func push(_ route: CartRoute) {
        cartPath.append(route)
    }

    func replaceTop(with route: CartRoute) {
        if !cartPath.isEmpty { cartPath.removeLast() }
        cartPath.append(route)
    }

    /// From a tapped notification. A checkout that was open stays underneath.
    func open(_ order: OrderModel) {
        if case .orderDetail = cartPath.last { cartPath.removeLast() }
        cartPath.append(.orderDetail(order))
        selectedTab = .cart
    }

    /// Closes the keyboard, sheets and alerts. They belong to the views that opened them, so only UIKit can close them all.
    /// Wait for this before opening a page: one that appears while an alert is closing stays blank.
    func clearScreen() async {
        for case let scene as UIWindowScene in UIApplication.shared.connectedScenes {
            scene.keyWindow?.endEditing(true)
            guard let root = scene.keyWindow?.rootViewController, root.presentedViewController != nil else { continue }
            await withCheckedContinuation { closed in
                root.dismiss(animated: true) { closed.resume() }
            }
        }
    }
}
