//
//  AppleMapView.swift
//  PP
//
//  Created by Ly Kimheng on 5/6/26.
//

import SwiftUI
import MapKit
import CoreLocation

struct AppleMapView: UIViewRepresentable {
    var coordinate: CLLocationCoordinate2D

    func makeUIView(context: Context) -> MKMapView {
        let mapView = MKMapView()
        mapView.showsUserLocation = true

        // set region around coordinate
        let region = MKCoordinateRegion(
            center: coordinate,
            span: MKCoordinateSpan(latitudeDelta: 0.01, longitudeDelta: 0.01)
        )
        mapView.setRegion(region, animated: false)

        // add marker
        let annotation = MKPointAnnotation()
        annotation.coordinate = coordinate
        mapView.addAnnotation(annotation)

        return mapView
    }

    func updateUIView(_ mapView: MKMapView, context: Context) {
        let pin = mapView.annotations.lazy.compactMap { $0 as? MKPointAnnotation }.first
        pin?.coordinate = coordinate
        pin?.title = LocalizedStringResource("Delivery Location").string(in: context.environment.locale)

        let region = MKCoordinateRegion(
            center: coordinate,
            span: MKCoordinateSpan(latitudeDelta: 0.01, longitudeDelta: 0.01)
        )
        mapView.setRegion(region, animated: true)
    }
}
