{{--
    HQ live dispatch. The map sits in a wire:ignore island so Leaflet keeps its
    state across polls; every poll (and every action) sends fresh marker data
    with the `dispatcher-map` browser event, and the island updates markers
    in place. The side panel is plain Livewire and re-renders on each poll.
--}}
@php
    $stats = $this->stats();
    $panel = $this->panel();
    $labels = [
        'battery' => __('dispatch_admin.dispatcher.tooltip.battery'),
        'lastSeen' => __('dispatch_admin.dispatcher.tooltip.last_seen'),
        'never' => __('dispatch_admin.dispatcher.tooltip.never'),
        'status' => __('dispatch_admin.dispatcher.tooltip.status'),
        'branch' => __('dispatch_admin.dispatcher.tooltip.branch'),
    ];
    $sections = [
        'alerts' => ['icon' => 'heroicon-m-exclamation-triangle', 'tone' => 'danger'],
        'waiting' => ['icon' => 'heroicon-m-clock', 'tone' => 'warning'],
        'on_road' => ['icon' => 'heroicon-m-truck', 'tone' => 'info'],
    ];
@endphp

<x-filament-panels::page>
    <style>
        .map-tiles-muted .leaflet-tile-pane { filter: saturate(0.45) brightness(1.04) contrast(0.95); }
        .map-tiles-dimmed .leaflet-tile-pane { filter: invert(1) hue-rotate(180deg) brightness(0.9) contrast(0.85) saturate(0.6); }
        .dsp { --dsp-card: #fff; --dsp-line: rgb(0 0 0 / .08); --dsp-muted: rgb(87 83 78); --dsp-soft: rgb(245 245 244); }
        .dark .dsp { --dsp-card: rgb(28 25 23); --dsp-line: rgb(255 255 255 / .09); --dsp-muted: rgb(168 162 158); --dsp-soft: rgb(41 37 36); }
        .dsp-stats { display: grid; gap: .75rem; grid-template-columns: repeat(2, minmax(0, 1fr)); }
        @media (min-width: 768px) { .dsp-stats { grid-template-columns: repeat(5, minmax(0, 1fr)); } }
        .dsp-stat { background: var(--dsp-card); border: 1px solid var(--dsp-line); border-radius: .9rem; padding: .85rem 1rem; }
        .dsp-stat-label { font-size: .75rem; letter-spacing: .02em; color: var(--dsp-muted); display: flex; align-items: center; gap: .4rem; }
        .dsp-stat-value { font-size: 1.6rem; font-weight: 700; line-height: 1.2; font-variant-numeric: tabular-nums; margin-top: .15rem; }
        .dsp-stat--danger .dsp-stat-value { color: #dc2626; }
        .dsp-dot { width: .55rem; height: .55rem; border-radius: 999px; display: inline-block; flex: none; }
        .dsp-grid { display: grid; gap: 1rem; margin-top: 1rem; }
        @media (min-width: 1024px) { .dsp-grid { grid-template-columns: minmax(0, 1fr) 24rem; } }
        .dsp-mapwrap { position: relative; background: var(--dsp-card); border: 1px solid var(--dsp-line); border-radius: 1rem; overflow: hidden; }
        .dsp-map { height: 68vh; min-height: 420px; }
        .dsp-legend { position: absolute; z-index: 500; inset-inline-start: .75rem; bottom: .75rem; display: flex; flex-wrap: wrap; gap: .35rem .85rem; padding: .5rem .75rem; border-radius: .7rem; font-size: .72rem; background: color-mix(in srgb, var(--dsp-card) 88%, transparent); backdrop-filter: blur(8px); border: 1px solid var(--dsp-line); }
        .dsp-legend span { display: inline-flex; align-items: center; gap: .35rem; }
        .dsp-live { position: absolute; z-index: 500; inset-inline-end: .75rem; top: .75rem; display: inline-flex; align-items: center; gap: .45rem; padding: .3rem .65rem; border-radius: 999px; font-size: .72rem; font-weight: 600; background: color-mix(in srgb, var(--dsp-card) 88%, transparent); border: 1px solid var(--dsp-line); backdrop-filter: blur(8px); }
        .dsp-live i { width: .45rem; height: .45rem; border-radius: 999px; background: #16a34a; animation: dsp-pulse 2s ease-out infinite; }
        .dsp-loading { position: absolute; inset: 0; display: grid; place-items: center; font-size: .85rem; color: var(--dsp-muted); }
        .dsp-panel { display: flex; flex-direction: column; gap: 1rem; max-height: calc(68vh + 2px); overflow-y: auto; padding-inline-end: .15rem; }
        @media (max-width: 1023px) { .dsp-panel { max-height: none; } }
        .dsp-section-head { display: flex; align-items: center; gap: .5rem; font-size: .8rem; font-weight: 600; text-transform: uppercase; letter-spacing: .06em; color: var(--dsp-muted); margin-bottom: .5rem; }
        .dsp-count { margin-inline-start: auto; font-size: .72rem; padding: .05rem .5rem; border-radius: 999px; background: var(--dsp-soft); font-variant-numeric: tabular-nums; }
        .dsp-card { background: var(--dsp-card); border: 1px solid var(--dsp-line); border-radius: .9rem; padding: .8rem .9rem; display: flex; flex-direction: column; gap: .45rem; transition: border-color .15s ease; }
        .dsp-card + .dsp-card { margin-top: .5rem; }
        .dsp-card:hover { border-color: color-mix(in srgb, var(--dsp-muted) 40%, transparent); }
        .dsp-card--danger { border-inline-start: 3px solid #dc2626; }
        .dsp-card--warning { border-inline-start: 3px solid #d97706; }
        .dsp-card--info { border-inline-start: 3px solid #2563eb; }
        .dsp-row { display: flex; align-items: center; gap: .5rem; flex-wrap: wrap; }
        .dsp-title { font-weight: 650; font-size: .9rem; }
        .dsp-meta { font-size: .78rem; color: var(--dsp-muted); }
        .dsp-codes { font-family: ui-monospace, SFMono-Regular, Menlo, monospace; font-size: .74rem; color: var(--dsp-muted); }
        .dsp-badge { font-size: .7rem; font-weight: 600; padding: .1rem .5rem; border-radius: 999px; background: var(--dsp-soft); }
        .dsp-badge--danger { background: rgb(220 38 38 / .12); color: #dc2626; }
        .dsp-actions { display: flex; flex-wrap: wrap; gap: .4rem; margin-top: .15rem; }
        .dsp-empty { font-size: .8rem; color: var(--dsp-muted); padding: .8rem .9rem; border: 1px dashed var(--dsp-line); border-radius: .9rem; }
        .dsp-branch-pin { width: 26px; height: 26px; border-radius: 8px; border: 2px solid #fff; box-shadow: 0 2px 8px rgb(0 0 0 / .35); display: grid; place-items: center; }
        .dsp-branch-pin::after { content: ''; width: 8px; height: 8px; border-radius: 2px; background: #fff; }
        .dsp-order-pin { width: 14px; height: 14px; border-radius: 999px; border: 2px solid #fff; background: #f59e0b; box-shadow: 0 1px 4px rgb(0 0 0 / .35); }
        .dsp-order-pin--alert { background: #dc2626; animation: dsp-ring 1.6s ease-out infinite; }
        .dsp-tip { font: 500 12px/1.45 inherit; }
        .dsp-tip b { font-weight: 700; }
        @keyframes dsp-pulse { 0% { box-shadow: 0 0 0 0 rgb(22 163 74 / .55); } 100% { box-shadow: 0 0 0 8px rgb(22 163 74 / 0); } }
        @keyframes dsp-ring { 0% { box-shadow: 0 0 0 0 rgb(220 38 38 / .6); } 100% { box-shadow: 0 0 0 12px rgb(220 38 38 / 0); } }
        @media (prefers-reduced-motion: reduce) { .dsp-live i, .dsp-order-pin--alert { animation: none; } }
    </style>

    <script>
        window.dispatcherMap = (data, labels) => {
            // Leaflet objects live outside Alpine's reactive proxy.
            const state = { map: null, tiles: null, layers: {}, markers: { branches: new Map(), drivers: new Map(), orders: new Map() } };

            return {
                data,
                labels,
                fitted: false,
                ready: false,
                async init() {
                    if (! window.L) {
                        if (! document.querySelector('link[data-leaflet]')) {
                            const css = document.createElement('link');
                            css.rel = 'stylesheet';
                            css.href = 'https://unpkg.com/leaflet@1.9.4/dist/leaflet.css';
                            css.dataset.leaflet = '1';
                            document.head.appendChild(css);
                        }
                        await new Promise((resolve) => {
                            const s = document.createElement('script');
                            s.src = 'https://unpkg.com/leaflet@1.9.4/dist/leaflet.js';
                            s.onload = resolve;
                            document.head.appendChild(s);
                        });
                    }
                    state.map = L.map(this.$refs.map, { zoomControl: true, attributionControl: true }).setView([24.7136, 46.6753], 11);
                    this.setTiles();
                    new MutationObserver(() => this.setTiles()).observe(document.documentElement, { attributes: true, attributeFilter: ['class'] });
                    state.layers = { branches: L.layerGroup().addTo(state.map), orders: L.layerGroup().addTo(state.map), drivers: L.layerGroup().addTo(state.map) };
                    this.ready = true;
                    this.render(this.data);
                },
                setTiles() {
                    const tiles = @js(app(\App\Domain\Maps\MapTiles::class)->forLocale(app()->getLocale()));
                    const dark = document.documentElement.classList.contains('dark');
                    const url = dark && tiles.tiles_dark ? tiles.tiles_dark : tiles.tiles;
                    state.map.getContainer().classList.toggle('map-tiles-dimmed', dark && ! tiles.tiles_dark);
                    state.map.getContainer().classList.toggle('map-tiles-muted', ! dark && tiles.tiles.includes('tile.openstreetmap.org'));
                    if (state.tiles && state.tiles._url === url) return;
                    if (state.tiles) state.map.removeLayer(state.tiles);
                    state.tiles = L.tileLayer(url, { attribution: tiles.attribution, maxZoom: tiles.max_zoom }).addTo(state.map);
                },
                esc(v) {
                    return String(v ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
                },
                sync(kind, items, create, update) {
                    const seen = new Set();
                    for (const item of items) {
                        const key = String(item.id);
                        seen.add(key);
                        const existing = state.markers[kind].get(key);
                        if (existing) {
                            update(existing, item);
                        } else {
                            const marker = create(item);
                            marker.addTo(state.layers[kind]);
                            state.markers[kind].set(key, marker);
                        }
                    }
                    for (const [key, marker] of state.markers[kind]) {
                        if (! seen.has(key)) {
                            state.layers[kind].removeLayer(marker);
                            state.markers[kind].delete(key);
                        }
                    }
                },
                driverTip(d) {
                    const battery = d.battery === null ? '—' : `${d.battery}%`;
                    return `<div class='dsp-tip' dir='auto'><b>${this.esc(d.name)}</b><br>${this.esc(this.labels.status)}: ${this.esc(d.status_label)}<br>${this.esc(this.labels.battery)}: ${battery}<br>${this.esc(this.labels.lastSeen)}: ${this.esc(d.last_seen ?? this.labels.never)}</div>`;
                },
                orderIcon(o) {
                    return L.divIcon({ className: '', html: `<div class='dsp-order-pin ${o.alerted ? 'dsp-order-pin--alert' : ''}'></div>`, iconSize: [14, 14], iconAnchor: [7, 7] });
                },
                orderTip(o) {
                    return `<div class='dsp-tip' dir='auto'><b>#${this.esc(o.code)}</b><br>${this.esc(this.labels.branch)}: ${this.esc(o.branch)}<br>${this.esc(o.status)}</div>`;
                },
                render(data) {
                    if (! this.ready || ! data) return;
                    this.sync('branches', data.branches, (b) => L.marker([b.lat, b.lng], {
                        icon: L.divIcon({ className: '', html: `<div class='dsp-branch-pin' style='background:${this.esc(b.color)}'></div>`, iconSize: [26, 26], iconAnchor: [13, 13] }),
                        zIndexOffset: 500,
                    }).bindTooltip(`<div class='dsp-tip' dir='auto'><b>${this.esc(b.brand)}</b><br>${this.esc(b.name)}</div>`), (m, b) => m.setLatLng([b.lat, b.lng]));
                    this.sync('orders', data.orders, (o) => L.marker([o.lat, o.lng], { icon: this.orderIcon(o) }).bindTooltip(this.orderTip(o)), (m, o) => {
                        m.setLatLng([o.lat, o.lng]);
                        m.setIcon(this.orderIcon(o));
                        m.setTooltipContent(this.orderTip(o));
                    });
                    this.sync('drivers', data.drivers, (d) => L.circleMarker([d.lat, d.lng], {
                        radius: 8, color: '#ffffff', weight: 2.5, fillColor: d.color, fillOpacity: 1,
                    }).bindTooltip(this.driverTip(d)), (m, d) => {
                        m.setLatLng([d.lat, d.lng]);
                        m.setStyle({ fillColor: d.color });
                        m.setTooltipContent(this.driverTip(d));
                    });
                    if (! this.fitted) {
                        const points = [...data.branches, ...data.drivers, ...data.orders].map((p) => [p.lat, p.lng]);
                        if (points.length) {
                            state.map.fitBounds(points, { padding: [40, 40], maxZoom: 14 });
                            this.fitted = true;
                        }
                    }
                },
            };
        };
    </script>

    <div class="dsp" wire:poll.10s="refresh">
        <div class="dsp-stats">
            <div class="dsp-stat">
                <div class="dsp-stat-label"><span class="dsp-dot" style="background:#16a34a"></span>{{ __('dispatch_admin.dispatcher.stats.online') }}</div>
                <div class="dsp-stat-value">{{ $stats['online'] }}</div>
            </div>
            <div class="dsp-stat">
                <div class="dsp-stat-label"><span class="dsp-dot" style="background:{{ \App\Filament\Pages\Dispatcher::STATUS_COLORS['available'] }}"></span>{{ __('dispatch_admin.dispatcher.stats.available') }}</div>
                <div class="dsp-stat-value">{{ $stats['available'] }}</div>
            </div>
            <div class="dsp-stat">
                <div class="dsp-stat-label"><span class="dsp-dot" style="background:{{ \App\Filament\Pages\Dispatcher::STATUS_COLORS['on_trip'] }}"></span>{{ __('dispatch_admin.dispatcher.stats.on_trip') }}</div>
                <div class="dsp-stat-value">{{ $stats['on_trip'] }}</div>
            </div>
            <div class="dsp-stat">
                <div class="dsp-stat-label"><span class="dsp-dot" style="background:#f59e0b"></span>{{ __('dispatch_admin.dispatcher.stats.waiting') }}</div>
                <div class="dsp-stat-value">{{ $stats['waiting'] }}</div>
            </div>
            <div @class(['dsp-stat', 'dsp-stat--danger' => $stats['alerts'] > 0])>
                <div class="dsp-stat-label"><span class="dsp-dot" style="background:#dc2626"></span>{{ __('dispatch_admin.dispatcher.stats.alerts') }}</div>
                <div class="dsp-stat-value">{{ $stats['alerts'] }}</div>
            </div>
        </div>

        <div class="dsp-grid">
            <div class="dsp-mapwrap">
                <div
                    wire:ignore
                    dir="ltr"
                    x-data="window.dispatcherMap(@js($this->mapData()), @js($labels))"
                    x-on:dispatcher-map.window="render($event.detail.data)"
                >
                    <div x-ref="map" class="dsp-map"></div>
                    <div class="dsp-loading" x-show="! ready">{{ __('dispatch_admin.dispatcher.map_loading') }}</div>
                </div>

                <div class="dsp-live"><i></i>{{ __('dispatch_admin.dispatcher.live') }} · {{ __('dispatch_admin.dispatcher.updated', ['time' => now()->format('H:i:s')]) }}</div>

                <div class="dsp-legend">
                    <span><i class="dsp-dot" style="background:#8A1538;border-radius:3px"></i>{{ __('dispatch_admin.dispatcher.legend.branch') }}</span>
                    @foreach (\App\Filament\Pages\Dispatcher::STATUS_COLORS as $status => $color)
                        <span><i class="dsp-dot" style="background:{{ $color }}"></i>{{ __('dispatch_admin.dispatcher.legend.'.$status) }}</span>
                    @endforeach
                    <span><i class="dsp-dot" style="background:#f59e0b"></i>{{ __('dispatch_admin.dispatcher.legend.order') }}</span>
                    <span><i class="dsp-dot" style="background:#dc2626"></i>{{ __('dispatch_admin.dispatcher.legend.alerted') }}</span>
                </div>
            </div>

            <div class="dsp-panel">
                @foreach ($sections as $key => $section)
                    <section>
                        <div class="dsp-section-head">
                            <x-filament::icon :icon="$section['icon']" class="h-4 w-4" />
                            {{ __('dispatch_admin.dispatcher.sections.'.$key) }}
                            <span class="dsp-count">{{ $panel[$key]->count() }}</span>
                        </div>

                        @forelse ($panel[$key] as $trip)
                            @php
                                $offer = $this->pendingOffer($trip);
                                $ar = app()->getLocale() === 'ar';
                                $brandColor = $trip->branch->brand->colors['primary'] ?? '#8A1538';
                            @endphp
                            <article class="dsp-card dsp-card--{{ $section['tone'] }}" wire:key="trip-{{ $key }}-{{ $trip->id }}">
                                <div class="dsp-row">
                                    <span class="dsp-title">{{ __('dispatch_admin.dispatcher.trip', ['id' => $trip->id]) }}</span>
                                    <span class="dsp-badge">{{ __('dispatch_admin.dispatcher.trip_status.'.$trip->status->value) }}</span>
                                    @if ($trip->alert_reason)
                                        <span class="dsp-badge dsp-badge--danger">{{ __('dispatch_admin.dispatcher.alert_reasons.'.$trip->alert_reason->value) }}</span>
                                    @endif
                                </div>
                                <div class="dsp-row dsp-meta">
                                    <span class="dsp-dot" style="background:{{ e($brandColor) }}"></span>
                                    <span>{{ $ar ? $trip->branch->name_ar : $trip->branch->name_en }}</span>
                                    <span>·</span>
                                    <span>{{ trans_choice('dispatch_admin.dispatcher.orders', $trip->orders->count(), ['count' => $trip->orders->count()]) }}</span>
                                    <span>·</span>
                                    <span>{{ __('dispatch_admin.dispatcher.due', ['time' => $trip->dispatch_at->diffForHumans()]) }}</span>
                                </div>
                                @if ($trip->orders->isNotEmpty())
                                    <div class="dsp-codes" dir="ltr">{{ $trip->orders->pluck('code')->map(fn ($c) => '#'.$c)->join('  ') }}</div>
                                @endif
                                @if ($offer)
                                    <div class="dsp-meta">{{ __('dispatch_admin.dispatcher.offered_to', ['name' => $offer->driver->user->name, 'time' => $offer->expires_at->diffForHumans()]) }}</div>
                                @elseif ($trip->driver)
                                    <div class="dsp-row dsp-meta">
                                        <span>{{ __('dispatch_admin.dispatcher.driver', ['name' => $trip->driver->user->name]) }}</span>
                                        @if ($trip->assigned_by)
                                            <span class="dsp-badge">{{ __('dispatch_admin.dispatcher.hand_picked') }}</span>
                                        @endif
                                    </div>
                                @endif
                                <div class="dsp-actions">
                                    @if ($trip->status->isUnassigned())
                                        {{ ($this->assignAction)(['trip' => $trip->id]) }}
                                    @endif
                                    @if ($offer)
                                        {{ ($this->cancelOfferAction)(['trip' => $trip->id]) }}
                                    @endif
                                    @if ($trip->status->isActive() && $trip->status !== \App\Domain\Dispatch\Enums\TripStatus::PickedUp)
                                        {{ ($this->redispatchAction)(['trip' => $trip->id]) }}
                                    @endif
                                </div>
                            </article>
                        @empty
                            <div class="dsp-empty">{{ __('dispatch_admin.dispatcher.empty.'.$key) }}</div>
                        @endforelse
                    </section>
                @endforeach
            </div>
        </div>
    </div>
</x-filament-panels::page>
