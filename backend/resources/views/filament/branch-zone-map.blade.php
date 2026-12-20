{{--
    Live preview of a branch's delivery zone. Re-renders when lat/lng or the
    GeoJSON changes (the wire:key changes with them).
--}}
@php
    $payload = ['lat' => $lat, 'lng' => $lng, 'zone' => $zone];
    $tiles = app(\App\Domain\Maps\MapTiles::class)->forLocale(app()->getLocale());
@endphp
<div
    wire:key="zone-map-{{ md5(json_encode($payload)) }}"
    wire:ignore
    x-data="{
        data: @js($payload),
        async init() {
            if (! window.L) {
                const css = document.createElement('link');
                css.rel = 'stylesheet';
                css.href = 'https://unpkg.com/leaflet@1.9.4/dist/leaflet.css';
                document.head.appendChild(css);
                await new Promise((resolve) => {
                    const s = document.createElement('script');
                    s.src = 'https://unpkg.com/leaflet@1.9.4/dist/leaflet.js';
                    s.onload = resolve;
                    document.head.appendChild(s);
                });
            }
            const centre = this.data.lat !== null ? [this.data.lat, this.data.lng] : [24.7136, 46.6753];
            const map = L.map(this.$refs.map, { scrollWheelZoom: false }).setView(centre, 12);
            L.tileLayer(@js($tiles['tiles']), {
                attribution: @js($tiles['attribution']), maxZoom: @js($tiles['max_zoom']),
            }).addTo(map);
            if (this.data.lat !== null) {
                L.circleMarker(centre, { radius: 7, color: '#1B1B1B', fillColor: '#8A1538', fillOpacity: 1, weight: 2 }).addTo(map);
            }
            if (this.data.zone) {
                try {
                    const layer = L.geoJSON(this.data.zone, { style: { color: '#8A1538', weight: 2, fillOpacity: 0.12 } }).addTo(map);
                    map.fitBounds(layer.getBounds(), { padding: [24, 24] });
                } catch (e) {}
            }
        },
    }"
    class="overflow-hidden rounded-xl ring-1 ring-gray-950/10 dark:ring-white/10"
>
    <div x-ref="map" style="height: 380px"></div>
    @unless ($zone)
        <p class="px-4 py-3 text-sm text-gray-500 dark:text-gray-400">
            No zone yet. Use <strong>Draw a circle</strong> above, or paste a GeoJSON Polygon drawn at geojson.io.
        </p>
    @endunless
</div>
