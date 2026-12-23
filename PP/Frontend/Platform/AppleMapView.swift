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
        annotation.title = "Delivery Location"
        mapView.addAnnotation(annotation)

        return mapView
    }

    func updateUIView(_ mapView: MKMapView, context: Context) {
        mapView.annotations.lazy.compactMap { $0 as? MKPointAnnotation }.first?.coordinate = coordinate
        let region = MKCoordinateRegion(
            center: coordinate,
            span: MKCoordinateSpan(latitudeDelta: 0.01, longitudeDelta: 0.01)
        )
        mapView.setRegion(region, animated: true)
    }
}
