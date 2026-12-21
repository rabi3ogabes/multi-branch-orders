{{--
    One car on the drive-thru window screen. $car comes from
    DriveThruWindow::card(); $kind is its section (window, close, coming,
    ordered). The plate is drawn like a Qatari plate, maroon band and all,
    so staff match it to the car at a glance; the car icon takes the car's
    colour. At the window a bar fills towards the branch's wait limit.
--}}
@php
    $t = fn (string $key, array $replace = []): string => __('drive_thru.window.'.$key, $replace);
    $late = $kind === 'window' && $car['late'];
    $share = $car['wait_share'] ?? null;
@endphp
<article class="dtw-card dtw-card--{{ $kind }} {{ $late ? 'dtw-card--late' : '' }}" wire:key="dtw-{{ $car['id'] }}">
    <div class="dtw-row">
        @if ($car['plate'] !== '')
            <span class="dtw-plate" aria-label="{{ $car['plate'] }}">
                <span class="dtw-plate-band" aria-hidden="true"><span>{{ __('drive_thru.window.qatar', [], 'ar') }}</span><span>{{ __('drive_thru.window.qatar', [], 'en') }}</span></span>
                <span class="dtw-plate-number">{{ $car['plate'] }}</span>
            </span>
        @endif
        <span class="dtw-code">#{{ $car['code'] }}</span>
    </div>

    @if ($car['color'] !== '' || $car['make'] !== '')
        <div class="dtw-car">
            <svg viewBox="0 0 32 32" aria-hidden="true">
                <path d="M6.5 14.5 8.6 9a3 3 0 0 1 2.8-1.9h9.2A3 3 0 0 1 23.4 9l2.1 5.5H26a2.5 2.5 0 0 1 2.5 2.5v5a1.5 1.5 0 0 1-1.5 1.5h-1.2a3 3 0 0 1-5.8 0h-8a3 3 0 0 1-5.8 0H5A1.5 1.5 0 0 1 3.5 22v-5A2.5 2.5 0 0 1 6 14.5h.5Z"
                    fill="{{ $car['swatch'] ?? 'currentColor' }}" fill-opacity="{{ $car['swatch'] === null ? '.18' : '1' }}" stroke="currentColor" stroke-opacity=".55" stroke-width="1.2" stroke-linejoin="round" />
                <path d="M9.2 14.5 10.8 10.2a1 1 0 0 1 .9-.7h8.6a1 1 0 0 1 .9.7l1.6 4.3Z" fill="#fff" fill-opacity=".75" stroke="currentColor" stroke-opacity=".35" stroke-width=".8" />
                <circle cx="10" cy="23.4" r="1.6" fill="#1c1917" /><circle cx="22" cy="23.4" r="1.6" fill="#1c1917" />
            </svg>
            <span>{{ trim($car['color'].' '.$car['make']) }}</span>
        </div>
    @endif

    @if ($kind === 'window' && $car['waiting'] !== null)
        <div class="dtw-wait {{ $late ? 'dtw-wait--late' : '' }}">
            <div class="dtw-wait-row">
                <span class="dtw-status {{ $car['status'] === 'ready' ? 'dtw-status--ready' : '' }} {{ $car['held'] ? 'dtw-status--held' : '' }}">{{ $car['status_label'] }}</span>
                <strong @if ($late) title="{{ $t('late') }}" @endif>
                    @if ($late)
                        <x-filament::icon icon="heroicon-m-exclamation-triangle" class="h-4 w-4" />
                    @endif
                    {{ $t('waiting', ['time' => $car['waiting']]) }}
                </strong>
            </div>
            @if ($share !== null)
                <div class="dtw-bar-track" role="presentation"><div class="dtw-bar-fill" style="width: {{ max(4, (int) round($share * 100)) }}%"></div></div>
            @endif
        </div>
    @else
        <div class="dtw-meta">
            <span class="dtw-status {{ $car['status'] === 'ready' ? 'dtw-status--ready' : '' }} {{ $car['held'] ? 'dtw-status--held' : '' }}">{{ $car['status_label'] }}</span>
            @if ($car['distance'] !== null)
                <span class="dtw-away">
                    <x-filament::icon icon="heroicon-m-map-pin" class="h-3.5 w-3.5" />
                    {{ $t('away', ['distance' => $car['distance']]) }}
                </span>
            @else
                <span>{{ $t('placed', ['time' => $car['placed']]) }}</span>
            @endif
        </div>
    @endif

    @if ($car['items'] !== [])
        <div class="dtw-items">
            @foreach ($car['items'] as $item)
                <span class="dtw-item">{{ $item }}</span>
            @endforeach
        </div>
    @endif

    @if ($car['can_ready'] || $car['can_hand'])
        <div class="dtw-actions">
            @if ($car['can_hand'])
                <x-filament::button
                    wire:click="handOver({{ $car['id'] }})"
                    wire:loading.attr="disabled"
                    icon="heroicon-m-check-badge"
                    size="{{ $kind === 'window' ? 'lg' : 'md' }}"
                >
                    {{ $t('hand_to_car') }}
                </x-filament::button>
            @else
                <x-filament::button
                    wire:click="markReady({{ $car['id'] }})"
                    wire:loading.attr="disabled"
                    color="gray"
                    icon="heroicon-m-shopping-bag"
                >
                    {{ $t('bag_ready') }}
                </x-filament::button>
            @endif
        </div>
    @endif
</article>
