{{-- One car on the drive-thru window screen. $car comes from DriveThruWindow::card(); $kind is its section. --}}
@php
    $t = fn (string $key, array $replace = []): string => __('drive_thru.window.'.$key, $replace);
@endphp
<article class="dtw-card dtw-card--{{ $kind }} {{ $kind === 'window' && $car['late'] ? 'dtw-card--late' : '' }}" wire:key="dtw-{{ $car['id'] }}">
    <div class="dtw-row">
        @if ($car['plate'] !== '')
            <span class="dtw-plate" aria-label="{{ $car['plate'] }}"><span>{{ $car['plate'] }}</span></span>
        @endif
        @if ($kind === 'window')
            @if ($car['lane'] !== null)
                <span class="dtw-lane">{{ $car['lane'] }}</span>
            @else
                <span class="dtw-lane dtw-lane--none">{{ $t('no_lane') }}</span>
            @endif
        @endif
    </div>

    @if ($car['color'] !== '' || $car['make'] !== '')
        <div class="dtw-car">
            @if ($car['swatch'] !== null)
                <span class="dtw-swatch" style="background: {{ $car['swatch'] }}" aria-hidden="true"></span>
            @endif
            <span>{{ trim($car['color'].' '.$car['make']) }}</span>
        </div>
    @endif

    <div class="dtw-meta">
        <span class="dtw-code">#{{ $car['code'] }}</span>
        <span class="dtw-status {{ $car['status'] === 'ready' ? 'dtw-status--ready' : '' }} {{ $car['held'] ? 'dtw-status--held' : '' }}">{{ $car['status_label'] }}</span>
        @if ($kind === 'window' && $car['waiting'] !== null)
            @if ($car['late'])
                <span class="dtw-wait dtw-wait--late" title="{{ $t('late') }}">
                    <x-filament::icon icon="heroicon-m-exclamation-triangle" class="h-3.5 w-3.5" />
                    {{ $t('waiting', ['time' => $car['waiting']]) }}
                </span>
            @else
                <span class="dtw-wait">{{ $t('waiting', ['time' => $car['waiting']]) }}</span>
            @endif
        @elseif ($car['distance'] !== null)
            <span class="dtw-away">
                <x-filament::icon icon="heroicon-m-map-pin" class="h-3.5 w-3.5" />
                {{ $t('away', ['distance' => $car['distance']]) }}
            </span>
        @else
            <span>{{ $t('placed', ['time' => $car['placed']]) }}</span>
        @endif
    </div>

    @if ($car['items'] !== [])
        <div class="dtw-items">{{ implode(' · ', $car['items']) }}</div>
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
