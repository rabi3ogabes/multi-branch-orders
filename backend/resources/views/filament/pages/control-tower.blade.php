{{--
    HQ control tower. KPI tiles, the map (a wire:ignore island fed by the
    `control-tower-map` browser event on every poll), the alerts feed and the
    brand / branch table. Everything re-renders on the 10-second poll.
--}}
@php
    $snapshot = $this->snapshot();
    $totals = $snapshot->totals;
    $feed = $this->feed();
    $open = $this->openCounts();
    $openTotal = array_sum($open);
    $rows = $this->level === 'brands' ? $snapshot->brands : $snapshot->branches;
    $onTime = $totals->onTimePercent();
    $labels = [
        'status' => __('control_tower.map.status'),
        'active' => __('control_tower.map.active'),
        'late' => __('control_tower.map.late'),
        'lastSeen' => __('control_tower.map.last_seen'),
        'never' => __('control_tower.map.never'),
    ];
    $tiles = [
        ['key' => 'active', 'icon' => 'heroicon-m-shopping-bag', 'value' => number_format($totals->active), 'tone' => null, 'hint' => __('control_tower.tiles.active_hint', ['n' => number_format($totals->ordersToday)])],
        ['key' => 'late', 'icon' => 'heroicon-m-clock', 'value' => number_format($totals->late), 'tone' => $totals->late > 0 ? 'danger' : null, 'hint' => __('control_tower.tiles.late_hint')],
        ['key' => 'unaccepted', 'icon' => 'heroicon-m-bell-alert', 'value' => number_format($totals->unaccepted), 'tone' => $totals->unaccepted > 0 ? 'warning' : null, 'hint' => __('control_tower.tiles.unaccepted_hint')],
        ['key' => 'drivers', 'icon' => 'heroicon-m-truck', 'value' => number_format((int) $totals->driversOnline), 'tone' => null, 'hint' => __('control_tower.tiles.drivers_hint', ['busy' => number_format($totals->driversBusy)])],
        ['key' => 'accept', 'icon' => 'heroicon-m-bolt', 'value' => $this->duration($totals->avgAcceptSeconds()), 'tone' => null, 'hint' => __('control_tower.tiles.accept_hint', ['n' => number_format($totals->accepted)])],
        ['key' => 'on_time', 'icon' => 'heroicon-m-check-badge', 'value' => $onTime === null ? '—' : rtrim(rtrim(number_format($onTime, 1), '0'), '.').'%', 'tone' => $onTime !== null && $onTime < 85 ? 'warning' : ($onTime !== null ? 'success' : null), 'hint' => __('control_tower.tiles.on_time_hint', ['n' => number_format($totals->delivered)])],
        ['key' => 'revenue', 'icon' => 'heroicon-m-banknotes', 'value' => $this->money($totals->revenue), 'tone' => null, 'hint' => __('control_tower.tiles.revenue_hint')],
    ];
@endphp

<x-filament-panels::page>
    <style>
        .map-tiles-muted .leaflet-tile-pane { filter: saturate(0.45) brightness(1.04) contrast(0.95); }
        .map-tiles-dimmed .leaflet-tile-pane { filter: invert(1) hue-rotate(180deg) brightness(0.9) contrast(0.85) saturate(0.6); }
        .ct { --ct-card: #fff; --ct-line: rgb(0 0 0 / .07); --ct-muted: rgb(87 83 78); --ct-soft: rgb(245 245 244); --ct-ink: rgb(28 25 23); }
        .dark .ct { --ct-card: rgb(28 25 23); --ct-line: rgb(255 255 255 / .08); --ct-muted: rgb(168 162 158); --ct-soft: rgb(41 37 36); --ct-ink: rgb(250 250 249); }
        .ct-tiles { display: grid; gap: .75rem; grid-template-columns: repeat(2, minmax(0, 1fr)); }
        @media (min-width: 768px) { .ct-tiles { grid-template-columns: repeat(4, minmax(0, 1fr)); } }
        @media (min-width: 1280px) { .ct-tiles { grid-template-columns: repeat(7, minmax(0, 1fr)); } }
        .ct-tile { position: relative; background: var(--ct-card); border: 1px solid var(--ct-line); border-radius: 1rem; padding: .9rem 1rem .85rem; overflow: hidden; }
        .ct-tile::before { content: ''; position: absolute; inset-inline-start: 0; top: 0; bottom: 0; width: 3px; background: transparent; }
        .ct-tile--danger::before { background: #dc2626; }
        .ct-tile--warning::before { background: #d97706; }
        .ct-tile--success::before { background: #16a34a; }
        .ct-tile-label { display: flex; align-items: center; gap: .4rem; font-size: .72rem; font-weight: 600; letter-spacing: .04em; text-transform: uppercase; color: var(--ct-muted); }
        .ct-tile-value { font-size: 1.55rem; font-weight: 700; line-height: 1.15; margin-top: .3rem; font-variant-numeric: tabular-nums; color: var(--ct-ink); white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
        .ct-tile--danger .ct-tile-value { color: #dc2626; }
        .ct-tile--warning .ct-tile-value { color: #b45309; }
        .dark .ct-tile--warning .ct-tile-value { color: #f59e0b; }
        .ct-tile-hint { font-size: .72rem; color: var(--ct-muted); margin-top: .2rem; }
        .ct-grid { display: grid; gap: 1rem; margin-top: 1rem; }
        @media (min-width: 1024px) { .ct-grid { grid-template-columns: minmax(0, 1fr) 25rem; } }
        .ct-mapwrap { position: relative; background: var(--ct-card); border: 1px solid var(--ct-line); border-radius: 1rem; overflow: hidden; }
        .ct-map { height: 60vh; min-height: 400px; }
        .ct-chip { position: absolute; z-index: 500; display: inline-flex; flex-wrap: wrap; align-items: center; gap: .35rem .8rem; padding: .4rem .7rem; border-radius: .75rem; font-size: .72rem; background: color-mix(in srgb, var(--ct-card) 88%, transparent); backdrop-filter: blur(8px); border: 1px solid var(--ct-line); }
        .ct-chip span { display: inline-flex; align-items: center; gap: .35rem; }
        .ct-legend { inset-inline-start: .75rem; bottom: .75rem; max-width: calc(100% - 1.5rem); }
        .ct-live { inset-inline-end: .75rem; top: .75rem; font-weight: 600; border-radius: 999px; }
        .ct-live i { width: .45rem; height: .45rem; border-radius: 999px; background: #16a34a; animation: ct-pulse 2s ease-out infinite; }
        .ct-loading { position: absolute; inset: 0; display: grid; place-items: center; font-size: .85rem; color: var(--ct-muted); }
        .ct-dot { width: .55rem; height: .55rem; border-radius: 999px; display: inline-block; flex: none; }
        .ct-feed { display: flex; flex-direction: column; background: var(--ct-card); border: 1px solid var(--ct-line); border-radius: 1rem; max-height: calc(60vh + 2px); min-height: 400px; overflow: hidden; }
        @media (max-width: 1023px) { .ct-feed { max-height: none; } }
        .ct-feed-head { display: flex; align-items: center; gap: .5rem; padding: .85rem 1rem; border-bottom: 1px solid var(--ct-line); }
        .ct-feed-title { font-weight: 650; font-size: .95rem; }
        .ct-feed-counts { display: flex; gap: .3rem; margin-inline-start: auto; }
        .ct-pill { font-size: .68rem; font-weight: 700; padding: .12rem .5rem; border-radius: 999px; font-variant-numeric: tabular-nums; }
        .ct-feed-list { overflow-y: auto; padding: .6rem; display: flex; flex-direction: column; gap: .5rem; flex: 1; }
        .ct-alert { position: relative; border: 1px solid var(--ct-line); border-radius: .85rem; padding: .7rem .8rem .7rem 1rem; display: flex; flex-direction: column; gap: .3rem; background: var(--ct-card); transition: border-color .15s ease, opacity .15s ease; }
        .ct-alert::before { content: ''; position: absolute; inset-inline-start: 0; top: .6rem; bottom: .6rem; width: 3px; border-radius: 3px; background: var(--ct-sev); }
        .ct-alert:hover { border-color: color-mix(in srgb, var(--ct-sev) 45%, transparent); }
        .ct-alert--done { opacity: .6; }
        .ct-alert-row { display: flex; align-items: center; gap: .45rem; flex-wrap: wrap; }
        .ct-alert-kind { font-size: .68rem; font-weight: 700; letter-spacing: .05em; text-transform: uppercase; color: var(--ct-sev); display: inline-flex; align-items: center; gap: .3rem; }
        .ct-alert-time { margin-inline-start: auto; font-size: .72rem; color: var(--ct-muted); white-space: nowrap; }
        .ct-alert-title { font-weight: 650; font-size: .88rem; line-height: 1.35; }
        .ct-alert-body { font-size: .8rem; color: var(--ct-muted); line-height: 1.45; }
        .ct-alert-foot { display: flex; align-items: center; gap: .5rem; font-size: .74rem; color: var(--ct-muted); margin-top: .1rem; }
        .ct-alert-foot > :last-child { margin-inline-start: auto; }
        .ct-empty { margin: auto; text-align: center; padding: 2rem 1rem; color: var(--ct-muted); font-size: .85rem; display: flex; flex-direction: column; align-items: center; gap: .5rem; }
        .ct-empty-icon { width: 2.5rem; height: 2.5rem; border-radius: 999px; display: grid; place-items: center; background: rgb(22 163 74 / .1); color: #16a34a; }
        .ct-empty b { color: var(--ct-ink); font-size: .9rem; }
        .ct-link { font-size: .74rem; font-weight: 600; color: var(--ct-muted); text-decoration: underline; text-underline-offset: 3px; cursor: pointer; background: none; border: 0; }
        .ct-table-card { margin-top: 1rem; background: var(--ct-card); border: 1px solid var(--ct-line); border-radius: 1rem; overflow: hidden; }
        .ct-table-head { display: flex; align-items: center; gap: .75rem; padding: .85rem 1rem; border-bottom: 1px solid var(--ct-line); flex-wrap: wrap; }
        .ct-seg { display: inline-flex; padding: .2rem; border-radius: .7rem; background: var(--ct-soft); margin-inline-start: auto; }
        .ct-seg button { font-size: .76rem; font-weight: 600; padding: .3rem .75rem; border-radius: .55rem; color: var(--ct-muted); transition: background .15s ease, color .15s ease; }
        .ct-seg button[aria-pressed='true'] { background: var(--ct-card); color: var(--ct-ink); box-shadow: 0 1px 2px rgb(0 0 0 / .08); }
        .ct-table-scroll { overflow-x: auto; }
        .ct-table { width: 100%; border-collapse: collapse; font-size: .82rem; }
        .ct-table th { text-align: start; font-size: .68rem; font-weight: 700; letter-spacing: .05em; text-transform: uppercase; color: var(--ct-muted); padding: .6rem 1rem; white-space: nowrap; background: color-mix(in srgb, var(--ct-soft) 55%, transparent); }
        .ct-table td { padding: .65rem 1rem; border-top: 1px solid var(--ct-line); white-space: nowrap; font-variant-numeric: tabular-nums; }
        .ct-table tbody tr:hover td { background: color-mix(in srgb, var(--ct-soft) 50%, transparent); }
        .ct-num { text-align: end !important; }
        .ct-name { font-weight: 600; display: inline-flex; align-items: center; gap: .5rem; }
        .ct-status { font-size: .68rem; font-weight: 700; padding: .1rem .5rem; border-radius: 999px; }
        .ct-bad { color: #dc2626; font-weight: 700; }
        .ct-warn { color: #b45309; font-weight: 700; }
        .dark .ct-warn { color: #f59e0b; }
        .ct-zero { color: var(--ct-muted); }
        .ct-branch-pin { width: 26px; height: 26px; border-radius: 8px; border: 2px solid #fff; box-shadow: 0 2px 8px rgb(0 0 0 / .35); display: grid; place-items: center; color: #fff; font: 700 11px/1 ui-sans-serif, system-ui; }
        .ct-tip { font: 500 12px/1.45 inherit; }
        .ct-tip b { font-weight: 700; }
        @keyframes ct-pulse { 0% { box-shadow: 0 0 0 0 rgb(22 163 74 / .55); } 100% { box-shadow: 0 0 0 8px rgb(22 163 74 / 0); } }
        @media (prefers-reduced-motion: reduce) { .ct-live i { animation: none; } }
    </style>

    <script>
        window.controlTowerMap = (data, labels) => {
            // Leaflet objects live outside Alpine's reactive proxy.
            const state = { map: null, tiles: null, layers: {}, markers: { branches: new Map(), drivers: new Map() } };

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
                    state.layers = { branches: L.layerGroup().addTo(state.map), drivers: L.layerGroup().addTo(state.map) };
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
                branchIcon(b) {
                    const count = b.active > 0 ? this.esc(b.active > 99 ? '99+' : b.active) : '';
                    return L.divIcon({ className: '', html: `<div class='ct-branch-pin' style='background:${this.esc(b.color)}'>${count}</div>`, iconSize: [26, 26], iconAnchor: [13, 13] });
                },
                branchTip(b) {
                    return `<div class='ct-tip' dir='auto'><b>${this.esc(b.brand)}</b> · ${this.esc(b.name)}<br>${this.esc(this.labels.status)}: ${this.esc(b.status_label)}<br>${this.esc(this.labels.active)}: ${this.esc(b.active)} · ${this.esc(this.labels.late)}: ${this.esc(b.late)}</div>`;
                },
                driverTip(d) {
                    return `<div class='ct-tip' dir='auto'><b>${this.esc(d.name)}</b><br>${this.esc(this.labels.status)}: ${this.esc(d.status_label)}<br>${this.esc(this.labels.lastSeen)}: ${this.esc(d.last_seen ?? this.labels.never)}</div>`;
                },
                render(data) {
                    if (! this.ready || ! data) return;
                    this.sync('branches', data.branches, (b) => L.marker([b.lat, b.lng], { icon: this.branchIcon(b), zIndexOffset: 500 }).bindTooltip(this.branchTip(b)), (m, b) => {
                        m.setLatLng([b.lat, b.lng]);
                        m.setIcon(this.branchIcon(b));
                        m.setTooltipContent(this.branchTip(b));
                    });
                    this.sync('drivers', data.drivers, (d) => L.circleMarker([d.lat, d.lng], {
                        radius: 7, color: '#ffffff', weight: 2.5, fillColor: d.color, fillOpacity: 1,
                    }).bindTooltip(this.driverTip(d)), (m, d) => {
                        m.setLatLng([d.lat, d.lng]);
                        m.setStyle({ fillColor: d.color });
                        m.setTooltipContent(this.driverTip(d));
                    });
                    if (! this.fitted) {
                        const points = [...data.branches, ...data.drivers].map((p) => [p.lat, p.lng]);
                        if (points.length) {
                            state.map.fitBounds(points, { padding: [40, 40], maxZoom: 14 });
                            this.fitted = true;
                        }
                    }
                },
            };
        };
    </script>

    <div class="ct" wire:poll.10s="refresh">
        <div class="ct-tiles">
            @foreach ($tiles as $tile)
                <div @class(['ct-tile', 'ct-tile--'.$tile['tone'] => $tile['tone'] !== null])>
                    <div class="ct-tile-label">
                        <x-filament::icon :icon="$tile['icon']" class="h-4 w-4" />
                        {{ __('control_tower.tiles.'.$tile['key']) }}
                    </div>
                    <div class="ct-tile-value" title="{{ $tile['value'] }}">{{ $tile['value'] }}</div>
                    <div class="ct-tile-hint">{{ $tile['hint'] }}</div>
                </div>
            @endforeach
        </div>

        <div class="ct-grid">
            <div class="ct-mapwrap">
                <div
                    wire:ignore
                    dir="ltr"
                    x-data="window.controlTowerMap(@js($this->mapData()), @js($labels))"
                    x-on:control-tower-map.window="render($event.detail.data)"
                >
                    <div x-ref="map" class="ct-map"></div>
                    <div class="ct-loading" x-show="! ready">{{ __('control_tower.map.loading') }}</div>
                </div>

                <div class="ct-chip ct-live"><i></i>{{ __('control_tower.live') }} · {{ __('control_tower.updated', ['time' => now()->format('H:i:s')]) }}</div>

                <div class="ct-chip ct-legend">
                    @foreach (\App\Filament\Pages\ControlTower::BRANCH_COLORS as $status => $color)
                        <span><i class="ct-dot" style="background:{{ $color }};border-radius:3px"></i>{{ __('control_tower.branch_status.'.$status) }}</span>
                    @endforeach
                    <span><i class="ct-dot" style="background:{{ \App\Filament\Pages\ControlTower::DRIVER_COLORS['available'] }}"></i>{{ __('control_tower.map.driver_available') }}</span>
                    <span><i class="ct-dot" style="background:{{ \App\Filament\Pages\ControlTower::DRIVER_COLORS['on_trip'] }}"></i>{{ __('control_tower.map.driver_busy') }}</span>
                </div>
            </div>

            <section class="ct-feed" aria-label="{{ __('control_tower.feed.title') }}">
                <div class="ct-feed-head">
                    <x-filament::icon icon="heroicon-m-bell" class="h-4 w-4" />
                    <span class="ct-feed-title">{{ __('control_tower.feed.title') }}</span>
                    <div class="ct-feed-counts">
                        @foreach (\App\Domain\Analytics\ControlTower\Enums\AlertSeverity::cases() as $severity)
                            @if ($open[$severity->value] > 0)
                                <span class="ct-pill" style="background:{{ $severity->color() }}1f;color:{{ $severity->color() }}" title="{{ $severity->label() }}">{{ $open[$severity->value] }}</span>
                            @endif
                        @endforeach
                    </div>
                    <button type="button" class="ct-link" wire:click="toggleAcknowledged">
                        {{ $this->showAcknowledged ? __('control_tower.feed.hide_acknowledged') : __('control_tower.feed.show_acknowledged') }}
                    </button>
                </div>

                <div class="ct-feed-list">
                    @forelse ($feed as $alert)
                        @php
                            $where = $alert->branch?->localized('name') ?? $alert->driver?->user?->name;
                            $tz = $alert->branch?->timezone ?: config('app.timezone');
                        @endphp
                        <article
                            wire:key="alert-{{ $alert->id }}"
                            @class(['ct-alert', 'ct-alert--done' => $alert->isAcknowledged()])
                            style="--ct-sev: {{ $alert->severity->color() }}"
                        >
                            <div class="ct-alert-row">
                                <span class="ct-alert-kind">
                                    <x-filament::icon :icon="$alert->kind->icon()" class="h-3.5 w-3.5" />
                                    {{ $alert->kind->label() }}
                                </span>
                                <span class="ct-alert-time" title="{{ $alert->created_at->setTimezone($tz)->format('Y-m-d H:i') }}">{{ $alert->created_at->diffForHumans() }}</span>
                            </div>
                            <div class="ct-alert-title" dir="auto">{{ $alert->localizedTitle() }}</div>
                            @if ($alert->localizedBody())
                                <div class="ct-alert-body" dir="auto">{{ $alert->localizedBody() }}</div>
                            @endif
                            <div class="ct-alert-foot">
                                @if ($where)
                                    <span dir="auto">{{ $where }}</span>
                                @endif
                                @if ($alert->isAcknowledged())
                                    <span>{{ __('control_tower.feed.acknowledged_by', ['name' => $alert->acknowledger?->name ?? '—', 'time' => $alert->acknowledged_at?->diffForHumans()]) }}</span>
                                @else
                                    <span>{{ ($this->acknowledgeAction)(['alert' => $alert->id]) }}</span>
                                @endif
                            </div>
                        </article>
                    @empty
                        <div class="ct-empty">
                            <span class="ct-empty-icon"><x-filament::icon icon="heroicon-m-check" class="h-5 w-5" /></span>
                            <b>{{ __('control_tower.feed.empty_title') }}</b>
                            <span>{{ __('control_tower.feed.empty_body') }}</span>
                        </div>
                    @endforelse
                </div>
            </section>
        </div>

        <section class="ct-table-card">
            <div class="ct-table-head">
                <span class="ct-feed-title">{{ __('control_tower.table.title') }}</span>
                <span class="ct-tile-hint">{{ __('control_tower.table.today_note') }}</span>
                <div class="ct-seg" role="group">
                    <button type="button" wire:click="setLevel('brands')" aria-pressed="{{ $this->level === 'brands' ? 'true' : 'false' }}">{{ __('control_tower.table.brands') }}</button>
                    <button type="button" wire:click="setLevel('branches')" aria-pressed="{{ $this->level === 'branches' ? 'true' : 'false' }}">{{ __('control_tower.table.branches') }}</button>
                </div>
            </div>

            @if ($rows === [])
                <div class="ct-empty">
                    <b>{{ __('control_tower.table.empty_title') }}</b>
                    <span>{{ __('control_tower.table.empty_body') }}</span>
                </div>
            @else
                <div class="ct-table-scroll">
                    <table class="ct-table">
                        <thead>
                            <tr>
                                <th>{{ $this->level === 'brands' ? __('control_tower.table.brand') : __('control_tower.table.branch') }}</th>
                                <th class="ct-num">{{ __('control_tower.table.active') }}</th>
                                <th class="ct-num">{{ __('control_tower.table.late') }}</th>
                                <th class="ct-num">{{ __('control_tower.table.unaccepted') }}</th>
                                <th class="ct-num">{{ __('control_tower.table.drivers_busy') }}</th>
                                <th class="ct-num">{{ __('control_tower.table.avg_accept') }}</th>
                                <th class="ct-num">{{ __('control_tower.table.on_time') }}</th>
                                <th class="ct-num">{{ __('control_tower.table.orders_today') }}</th>
                                <th class="ct-num">{{ __('control_tower.table.revenue') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($rows as $row)
                                @php
                                    $f = $row->figures;
                                    $pct = $f->onTimePercent();
                                @endphp
                                <tr wire:key="row-{{ $this->level }}-{{ $row->id }}">
                                    <td>
                                        <span class="ct-name" dir="auto">
                                            {{ $row->name() }}
                                            @if ($row->status)
                                                @php $color = \App\Filament\Pages\ControlTower::BRANCH_COLORS[$row->status->value]; @endphp
                                                <span class="ct-status" style="background:{{ $color }}1f;color:{{ $color }}">{{ \App\Filament\Pages\ControlTower::branchStatusLabel($row->status) }}</span>
                                            @endif
                                        </span>
                                    </td>
                                    <td class="ct-num">{{ number_format($f->active) }}</td>
                                    <td @class(['ct-num', 'ct-bad' => $f->late > 0, 'ct-zero' => $f->late === 0])>{{ number_format($f->late) }}</td>
                                    <td @class(['ct-num', 'ct-warn' => $f->unaccepted > 0, 'ct-zero' => $f->unaccepted === 0])>{{ number_format($f->unaccepted) }}</td>
                                    <td class="ct-num">{{ number_format($f->driversBusy) }}</td>
                                    <td class="ct-num">{{ $this->duration($f->avgAcceptSeconds()) }}</td>
                                    <td @class(['ct-num', 'ct-warn' => $pct !== null && $pct < 85])>{{ $pct === null ? '—' : rtrim(rtrim(number_format($pct, 1), '0'), '.').'%' }}</td>
                                    <td class="ct-num">{{ number_format($f->ordersToday) }}</td>
                                    <td class="ct-num">{{ $this->money($f->revenue) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </section>
    </div>
</x-filament-panels::page>
