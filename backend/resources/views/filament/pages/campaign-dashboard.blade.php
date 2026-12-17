{{--
    Campaign dashboard: the sends → opens → orders → revenue funnel per
    campaign and broadcast variant, and the segment overview. Money arrives
    in minor units; every figure is tabular so columns line up.
--}}
@php
    $report = $this->report();
    $segments = $this->segments();
    $currency = $this->currency();
    $money = fn (int $minor) => \App\Filament\Support\Money::formatIn($minor, $currency);
    $t = fn (string $key, array $replace = []) => __('marketing.admin.dashboard.'.$key, $replace);
    $totals = $report['totals'];
    $active = $this->activePreset();
    $segmentTotal = array_sum($segments);
@endphp

<x-filament-panels::page>
    <style>
        .mkd { --mkd-card: #fff; --mkd-line: rgb(0 0 0 / .08); --mkd-muted: rgb(87 83 78); --mkd-soft: rgb(245 245 244); --mkd-accent: #D98A1F; }
        .dark .mkd { --mkd-card: rgb(28 25 23); --mkd-line: rgb(255 255 255 / .09); --mkd-muted: rgb(168 162 158); --mkd-soft: rgb(41 37 36); }
        .mkd-bar { display: flex; flex-wrap: wrap; align-items: center; gap: .75rem; }
        .mkd-periods { display: inline-flex; gap: .25rem; padding: .25rem; border-radius: 999px; background: var(--mkd-soft); border: 1px solid var(--mkd-line); }
        .mkd-period { font-size: .8rem; font-weight: 600; padding: .35rem .9rem; border-radius: 999px; color: var(--mkd-muted); transition: background-color .2s ease-out, color .2s ease-out; }
        .mkd-period[aria-pressed="true"] { background: var(--mkd-card); color: inherit; box-shadow: 0 1px 2px rgb(0 0 0 / .08); }
        .mkd-range { display: inline-flex; align-items: center; gap: .4rem; font-size: .8rem; color: var(--mkd-muted); }
        .mkd-range input { font-size: .8rem; border-radius: .6rem; border: 1px solid var(--mkd-line); background: var(--mkd-card); padding: .35rem .55rem; color: inherit; font-variant-numeric: tabular-nums; }
        .mkd-funnel { display: grid; gap: .75rem; grid-template-columns: repeat(2, minmax(0, 1fr)); margin-top: 1rem; }
        @media (min-width: 1024px) { .mkd-funnel { grid-template-columns: repeat(4, minmax(0, 1fr)); } }
        .mkd-stat { position: relative; background: var(--mkd-card); border: 1px solid var(--mkd-line); border-radius: .9rem; padding: .9rem 1rem; }
        .mkd-stat-label { font-size: .75rem; letter-spacing: .02em; color: var(--mkd-muted); }
        .mkd-stat-value { font-size: 1.6rem; font-weight: 700; line-height: 1.2; font-variant-numeric: tabular-nums; margin-top: .2rem; }
        .mkd-stat-rate { font-size: .75rem; color: var(--mkd-muted); margin-top: .15rem; font-variant-numeric: tabular-nums; }
        .mkd-stat--money .mkd-stat-value { color: #16a34a; }
        .mkd-card { background: var(--mkd-card); border: 1px solid var(--mkd-line); border-radius: 1rem; overflow: hidden; margin-top: 1rem; }
        .mkd-card h3 { font-size: .8rem; font-weight: 600; text-transform: uppercase; letter-spacing: .06em; color: var(--mkd-muted); padding: .9rem 1rem .5rem; }
        .mkd-table { width: 100%; font-size: .85rem; border-collapse: collapse; }
        .mkd-table th { text-align: start; font-weight: 600; font-size: .72rem; color: var(--mkd-muted); padding: .45rem 1rem; border-bottom: 1px solid var(--mkd-line); white-space: nowrap; }
        .mkd-table td { padding: .55rem 1rem; border-bottom: 1px solid var(--mkd-line); font-variant-numeric: tabular-nums; }
        .mkd-table tr:last-child td { border-bottom: 0; }
        .mkd-num { text-align: end !important; }
        .mkd-name { font-weight: 600; }
        .mkd-sub { display: block; font-size: .72rem; color: var(--mkd-muted); font-weight: 400; }
        .mkd-pill { display: inline-block; font-size: .7rem; font-weight: 600; padding: .1rem .5rem; border-radius: 999px; background: var(--mkd-soft); border: 1px solid var(--mkd-line); }
        .mkd-meter { height: .3rem; border-radius: 999px; background: var(--mkd-soft); overflow: hidden; margin-top: .3rem; min-width: 4rem; }
        .mkd-meter > span { display: block; height: 100%; background: var(--mkd-accent); border-radius: inherit; transition: width .3s ease-out; }
        .mkd-empty { padding: 2rem 1rem; text-align: center; color: var(--mkd-muted); font-size: .85rem; }
        .mkd-segments { display: grid; gap: .75rem; grid-template-columns: repeat(2, minmax(0, 1fr)); padding: 0 1rem 1rem; }
        @media (min-width: 1024px) { .mkd-segments { grid-template-columns: repeat(5, minmax(0, 1fr)); } }
        .mkd-segment { border: 1px solid var(--mkd-line); border-radius: .8rem; padding: .7rem .85rem; }
        .mkd-segment-count { font-size: 1.3rem; font-weight: 700; font-variant-numeric: tabular-nums; }
    </style>

    <div class="mkd">
        <div class="mkd-bar">
            <div class="mkd-periods" role="group" aria-label="{{ $t('period') }}">
                @foreach (\App\Filament\Pages\CampaignDashboard::PRESETS as $days)
                    <button type="button" class="mkd-period" wire:click="preset({{ $days }})" aria-pressed="{{ $active === $days ? 'true' : 'false' }}">
                        {{ $t('last_days', ['count' => $days]) }}
                    </button>
                @endforeach
            </div>
            <label class="mkd-range">
                {{ $t('from') }} <input type="date" wire:model.live="from" max="{{ $to }}">
            </label>
            <label class="mkd-range">
                {{ $t('to') }} <input type="date" wire:model.live="to" min="{{ $from }}">
            </label>
        </div>

        <div class="mkd-funnel">
            <div class="mkd-stat">
                <div class="mkd-stat-label">{{ $t('sends') }}</div>
                <div class="mkd-stat-value">{{ number_format($totals['sends']) }}</div>
            </div>
            <div class="mkd-stat">
                <div class="mkd-stat-label">{{ $t('opens') }}</div>
                <div class="mkd-stat-value">{{ number_format($totals['opens']) }}</div>
                <div class="mkd-stat-rate">{{ $t('open_rate_of', ['rate' => number_format($totals['open_rate'], 1)]) }}</div>
            </div>
            <div class="mkd-stat">
                <div class="mkd-stat-label">{{ $t('orders') }}</div>
                <div class="mkd-stat-value">{{ number_format($totals['orders']) }}</div>
                <div class="mkd-stat-rate">{{ $t('conversion_of', ['rate' => number_format($totals['conversion_rate'], 1)]) }}</div>
            </div>
            <div class="mkd-stat mkd-stat--money">
                <div class="mkd-stat-label">{{ $t('revenue') }}</div>
                <div class="mkd-stat-value">{{ $money($totals['revenue']) }}</div>
            </div>
        </div>

        <section class="mkd-card">
            <h3>{{ $t('by_campaign') }}</h3>
            @if ($report['rows'] === [])
                <div class="mkd-empty">{{ $t('empty') }}</div>
            @else
                <div style="overflow-x: auto">
                    <table class="mkd-table">
                        <thead>
                            <tr>
                                <th>{{ $t('campaign') }}</th>
                                <th>{{ $t('variant') }}</th>
                                <th class="mkd-num">{{ $t('sends') }}</th>
                                <th class="mkd-num">{{ $t('opens') }}</th>
                                <th class="mkd-num">{{ $t('open_rate') }}</th>
                                <th class="mkd-num">{{ $t('orders') }}</th>
                                <th class="mkd-num">{{ $t('conversion_rate') }}</th>
                                <th class="mkd-num">{{ $t('revenue') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($report['rows'] as $row)
                                <tr>
                                    <td>
                                        <span class="mkd-name">{{ $row['name'] }}</span>
                                        <span class="mkd-sub">{{ $row['kind'] === 'broadcast' ? $t('broadcast') : __('marketing.triggers.'.$row['trigger']) }}</span>
                                    </td>
                                    <td>@if ($row['variant'] !== null)<span class="mkd-pill">{{ $row['variant'] }}</span>@else — @endif</td>
                                    <td class="mkd-num">{{ number_format($row['sends']) }}</td>
                                    <td class="mkd-num">{{ number_format($row['opens']) }}</td>
                                    <td class="mkd-num">
                                        {{ number_format($row['open_rate'], 1) }}%
                                        <div class="mkd-meter"><span style="width: {{ min(100, $row['open_rate']) }}%"></span></div>
                                    </td>
                                    <td class="mkd-num">{{ number_format($row['orders']) }}</td>
                                    <td class="mkd-num">{{ number_format($row['conversion_rate'], 1) }}%</td>
                                    <td class="mkd-num">{{ $money($row['revenue']) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </section>

        <section class="mkd-card">
            <h3>{{ $t('segments') }}</h3>
            @if ($segmentTotal === 0)
                <div class="mkd-empty">{{ $t('segments_empty') }}</div>
            @else
                <div class="mkd-segments">
                    @foreach ($segments as $segment => $count)
                        <div class="mkd-segment">
                            <div class="mkd-stat-label">{{ __('marketing.segments.'.$segment) }}</div>
                            <div class="mkd-segment-count">{{ number_format($count) }}</div>
                            <div class="mkd-meter"><span style="width: {{ round($count * 100 / $segmentTotal) }}%"></span></div>
                        </div>
                    @endforeach
                </div>
            @endif
        </section>
    </div>
</x-filament-panels::page>
