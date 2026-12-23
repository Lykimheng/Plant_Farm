//
//  APIResponses.swift
//  PP
//
//  Created by Ly Kimheng on 12/8/26.
//

import CoreLocation
import Foundation

// MARK: - Generic

nonisolated struct StatusResponse: APIResponse {
    let success: Bool
    let message: String?
}

// MARK: - Auth

nonisolated struct UserResponse: APIResponse {
    let success: Bool
    let message: String?
    let user: UserDTO?
    let token: String?
}

nonisolated struct UserDTO: Decodable {
    let id: Int
    let name: String
    let email: String
    let location: String
    let avatar: String?
}

nonisolated struct AvatarResponse: APIResponse {
    let success: Bool
    let message: String?
    let avatarURL: String?

    enum CodingKeys: String, CodingKey {
        case success, message
        case avatarURL = "avatar_url"
    }
}

nonisolated struct BlockedUsersResponse: APIResponse {
    let success: Bool
    let message: String?
    let users: [BlockedUser]
}

nonisolated struct BlockedUser: Decodable, Identifiable, Hashable {
    let id: Int
    let name: String
    let avatar: String
}

// MARK: - Catalog

nonisolated struct PlantsResponse: APIResponse {
    let success: Bool
    let message: String?
    let plants: [PlantDTO]
}

nonisolated struct PlantDTO: Decodable {
    let id: Int
    let image: String
    let name: String
    let type: String
    let typePlant: String
    let price: Double
    let description: String
    let rating: Double
    let counting: Int
    let isPopular: Bool
    let discountPrice: Double?
    let watering: String?
    let sunlight: String?
    let careLevel: String?
    let wateringTip: String?
    let inStock: Bool?

    enum CodingKeys: String, CodingKey {
        case id, image, name, type, price, description, rating, counting, watering, sunlight
        case typePlant = "type_plant"
        case isPopular = "is_popular"
        case discountPrice = "discount_price"
        case careLevel = "care_level"
        case wateringTip = "watering_tip"
        case inStock = "in_stock"
    }

    var plant: PlantModel {
        PlantModel(
            id: id, image: image, name: name, type: type,
            typePlant: typePlant, price: price,
            description: description, rating: rating, counting: counting,
            watering: watering.flatMap(WateringInterval.init(rawValue:)),
            sunlight: sunlight.flatMap(SunlightNeed.init(rawValue:)),
            careLevel: careLevel.flatMap(MyPlantModel.CareLevel.init(rawValue:)),
            wateringTip: wateringTip,
            inStock: inStock ?? true
        )
    }

    var specialOffer: PlantListing? {
        guard let discountPrice, discountPrice < price else { return nil }
        return PlantListing(plant, discountPrice: discountPrice)
    }
}

nonisolated struct BannersResponse: APIResponse {
    let success: Bool
    let message: String?
    let banners: [BannerModel]
}

nonisolated struct PerksResponse: APIResponse {
    let success: Bool
    let message: String?
    let perks: [PerkModel]
}

// MARK: - My plants

nonisolated struct MyPlantsResponse: APIResponse {
    let success: Bool
    let message: String?
    let plants: [MyPlantDTO]
}

nonisolated struct MyPlantDTO: Decodable {
    let id: Int
    let image: String
    let name: String
    let species: String
    let careLevel: String
    let nextWatering: String
    let sunlight: String

    enum CodingKeys: String, CodingKey {
        case id, image, name, species, sunlight
        case careLevel = "care_level"
        case nextWatering = "next_watering"
    }

    var myPlant: MyPlantModel {
        MyPlantModel(
            apiId: id,
            image: image,
            name: name,
            species: species,
            careLevel: MyPlantModel.CareLevel(rawValue: careLevel) ?? .easy,
            nextWatering: nextWatering,
            sunlight: sunlight
        )
    }
}

nonisolated struct AddMyPlantResponse: APIResponse {
    let success: Bool
    let message: String?
    let plantId: Int?

    enum CodingKeys: String, CodingKey {
        case success, message
        case plantId = "plant_id"
    }
}

// MARK: - Orders

nonisolated struct OrdersResponse: APIResponse {
    let success: Bool
    let message: String?
    let orders: [OrderDTO]
}

nonisolated struct OrderDTO: Decodable {
    let id: Int
    let orderNumber: String
    let status: String
    let total: Double
    let deliveryAddress: String
    let paymentMethod: String?
    let paymentStatus: String?
    let createdAt: String?
    let contactPhone: String?
    let deliveryNotes: String?
    let latitude: Double?
    let longitude: Double?
    let deliveryOption: String?
    let delivery: DeliveryDTO?
    let items: [OrderItemDTO]

    enum CodingKeys: String, CodingKey {
        case id, status, total, latitude, longitude, delivery, items
        case orderNumber = "order_number"
        case contactPhone = "contact_phone"
        case deliveryNotes = "delivery_notes"
        case deliveryAddress = "delivery_address"
        case deliveryOption = "delivery_option"
        case paymentMethod = "payment_method"
        case paymentStatus = "payment_status"
        case createdAt = "created_at"
    }

    var order: OrderModel {
        OrderModel(
            apiId: id,
            orderNumber: orderNumber,
            placedAt: OrderDateFormat.parse(createdAt),
            status: OrderModel.OrderStatus(apiValue: status),
            items: items.map(\.cartItem),
            total: total,
            deliveryAddress: deliveryAddress,
            contactPhone: contactPhone ?? "",
            deliveryNotes: deliveryNotes ?? "",
            coordinate: coordinate,
            deliveryOption: DeliveryOption.with(id: deliveryOption ?? ""),
            delivery: delivery?.delivery,
            paymentMethod: PaymentMethod.with(id: paymentMethod ?? ""),
            paymentStatus: OrderModel.PaymentStatus(apiValue: paymentStatus)
        )
    }

    private var coordinate: CLLocationCoordinate2D? {
        guard let latitude, let longitude else { return nil }
        return CLLocationCoordinate2D(latitude: latitude, longitude: longitude)
    }
}

nonisolated struct DeliveryDTO: Decodable {
    let status: String
    let driverName: String?
    let acceptedAt: String?
    let pickedUpAt: String?
    let deliveredAt: String?
    let photoURL: String?

    enum CodingKeys: String, CodingKey {
        case status
        case driverName = "driver_name"
        case acceptedAt = "accepted_at"
        case pickedUpAt = "picked_up_at"
        case deliveredAt = "delivered_at"
        case photoURL = "photo_url"
    }

    var delivery: OrderModel.Delivery {
        OrderModel.Delivery(
            status: OrderModel.Delivery.Status(rawValue: status) ?? .ready,
            driverName: driverName,
            acceptedAt: acceptedAt.map(OrderDateFormat.parse),
            pickedUpAt: pickedUpAt.map(OrderDateFormat.parse),
            deliveredAt: deliveredAt.map(OrderDateFormat.parse),
            photoURL: photoURL
        )
    }
}

nonisolated struct OrderItemDTO: Decodable {
    let plantId: Int
    let plantName: String
    let price: Double
    let quantity: Int
    let image: String?

    enum CodingKeys: String, CodingKey {
        case price, quantity, image
        case plantId = "plant_id"
        case plantName = "plant_name"
    }

    var cartItem: CartItem {
        CartItem(
            plant: PlantModel(
                id: plantId,
                image: image ?? "",
                name: plantName,
                type: "",
                typePlant: "",
                price: price,
                description: "",
                rating: 0,
                counting: 0
            ),
            quantity: quantity
        )
    }
}

nonisolated struct PlaceOrderResponse: APIResponse {
    let success: Bool
    let message: String?
    let orderId: Int?
    let total: Double?

    enum CodingKeys: String, CodingKey {
        case success, message, total
        case orderId = "order_id"
    }
}

// MARK: - Payments

nonisolated struct PaymentResponse: APIResponse {
    let success: Bool
    let message: String?
    let paymentStatus: String?
    let payment: PaymentDTO?

    enum CodingKeys: String, CodingKey {
        case success, message, payment
        case paymentStatus = "payment_status"
    }

    var update: PaymentUpdate {
        PaymentUpdate(
            orderPaymentStatus: OrderModel.PaymentStatus(apiValue: paymentStatus),
            session: payment?.session
        )
    }
}

nonisolated struct PaymentDTO: Decodable {
    let tranId: String
    let method: String
    let status: String
    let amount: Double
    let expiresAt: String?
    let deeplink: String?
    let qrString: String?
    let checkoutHTML: String?
    let checkoutBaseURL: String?

    enum CodingKeys: String, CodingKey {
        case method, status, amount, deeplink
        case tranId = "tran_id"
        case expiresAt = "expires_at"
        case qrString = "qr_string"
        case checkoutHTML = "checkout_html"
        case checkoutBaseURL = "checkout_base_url"
    }

    var session: PaymentSession {
        PaymentSession(
            tranId: tranId,
            method: PaymentMethod.with(id: method),
            status: PaymentSession.Status(apiValue: status),
            amount: amount,
            expiresAt: OrderDateFormat.parse(expiresAt),
            deeplink: deeplink.flatMap(URL.init(string:)),
            qrString: qrString,
            cardForm: checkoutHTML.map {
                PaymentSession.CardForm(html: $0, baseURL: checkoutBaseURL.flatMap(URL.init(string:)))
            }
        )
    }
}

// MARK: - Notifications

nonisolated struct NotificationsResponse: APIResponse {
    let success: Bool
    let message: String?
    let notifications: [NotificationDTO]
}

nonisolated struct NotificationDTO: Decodable {
    let id: Int
    let title: String
    let message: String
    let type: String
    let isRead: Int
    let createdAt: String?
    let orderNumber: String?

    enum CodingKeys: String, CodingKey {
        case id, title, message, type
        case isRead = "is_read"
        case createdAt = "created_at"
        case orderNumber = "order_number"
    }

    var notification: NotificationModel {
        NotificationModel(
            apiId: id,
            title: title,
            message: message,
            date: OrderDateFormat.parse(createdAt),
            type: NotificationModel.NotificationType(apiValue: type),
            isRead: isRead == 1,
            orderNumber: orderNumber
        )
    }
}

// MARK: - Shared date parsing

nonisolated enum OrderDateFormat {
    private static let parser: DateFormatter = {
        let formatter = DateFormatter()
        formatter.locale = Locale(identifier: "en_US_POSIX")
        formatter.timeZone = TimeZone(identifier: "UTC")
        formatter.dateFormat = "yyyy-MM-dd HH:mm:ss"
        return formatter
    }()

    static func parse(_ string: String?) -> Date {
        guard let string, let date = parser.date(from: string) else { return Date() }
        return date
    }
}
