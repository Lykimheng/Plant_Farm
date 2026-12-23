@if ($latitude !== null && $longitude !== null)
    @php
        // roughly 800 m across, enough to recognise the streets around the pin
        $box = implode(',', [$longitude - 0.004, $latitude - 0.003, $longitude + 0.004, $latitude + 0.003]);
    @endphp

    <div wire:ignore>
        <iframe
            class="driver-map"
            title="Map of the delivery location"
            loading="lazy"
            src="https://www.openstreetmap.org/export/embed.html?{{ http_build_query(['bbox' => $box, 'layer' => 'mapnik', 'marker' => "{$latitude},{$longitude}"]) }}"
        ></iframe>
    </div>
    <p class="driver-hint">The pin may only show the street. Go by the address for the house number.</p>
@else
    <p class="driver-hint">There's no exact location for this address. Call the customer if you can't find it.</p>
@endif
