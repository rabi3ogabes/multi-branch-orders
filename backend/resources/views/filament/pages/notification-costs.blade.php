{{--
    Notification cost report. Money arrives in minor units and is formatted
    with the panel's Money helper; every figure is tabular so columns align.
--}}
@php
    $report = $this->report();
    $currency = $report['currency'];
    $money = fn (int $minor) => \App\Filament\Support\Money::formatIn($minor, $currency);
    $t = fn (string $key) => __('notifications.admin.costs.'.$key);
    $totals = $report['totals'];
    $freeShare = $totals['sent'] > 0 ? round($totals['free'] * 100 / $totals['sent']) : 100;
@endphp

<x-filament-panels::page>
    <style>
        .ncr { --ncr-card: #fff; --ncr-line: rgb(0 0 0 / .08); --ncr-muted: rgb(87 83 78); --ncr-soft: rgb(245 245 244); }
        .dark .ncr { --ncr-card: rgb(28 25 23); --ncr-line: rgb(255 255 255 / .09); --ncr-muted: rgb(168 162 158); --ncr-soft: rgb(41 37 36); }
        .ncr-periods { display: inline-flex; gap: .25rem; padding: .25rem; border-radius: 999px; background: var(--ncr-soft); border: 1px solid var(--ncr-line); }
        .ncr-period { font-size: .8rem; font-weight: 600; padding: .35rem .9rem; border-radius: 999px; color: var(--ncr-muted); transition: background-color .2s ease-out, color .2s ease-out; }
        .ncr-period[aria-pressed="true"] { background: var(--ncr-card); color: inherit; box-shadow: 0 1px 2px rgb(0 0 0 / .08); }
        .ncr-stats { display: grid; gap: .75rem; grid-template-columns: repeat(2, minmax(0, 1fr)); margin-top: 1rem; }
        @media (min-width: 1024px) { .ncr-stats { grid-template-columns: repeat(4, minmax(0, 1fr)); } }
        .ncr-stat { background: var(--ncr-card); border: 1px solid var(--ncr-line); border-radius: .9rem; padding: .9rem 1rem; }
        .ncr-stat-label { font-size: .75rem; letter-spacing: .02em; color: var(--ncr-muted); }
        .ncr-stat-value { font-size: 1.6rem; font-weight: 700; line-height: 1.2; font-variant-numeric: tabular-nums; margin-top: .2rem; }
        .ncr-stat--good .ncr-stat-value { color: #16a34a; }
        .ncr-grid { display: grid; gap: 1rem; margin-top: 1rem; }
        @media (min-width: 1024px) { .ncr-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
        .ncr-card { background: var(--ncr-card); border: 1px solid var(--ncr-line); border-radius: 1rem; overflow: hidden; }
        .ncr-card h3 { font-size: .8rem; font-weight: 600; text-transform: uppercase; letter-spacing: .06em; color: var(--ncr-muted); padding: .9rem 1rem .5rem; }
        .ncr-table { width: 100%; font-size: .85rem; border-collapse: collapse; }
        .ncr-table th { text-align: start; font-weight: 600; font-size: .72rem; color: var(--ncr-muted); padding: .45rem 1rem; border-bottom: 1px solid var(--ncr-line); }
        .ncr-table td { padding: .55rem 1rem; border-bottom: 1px solid var(--ncr-line); font-variant-numeric: tabular-nums; }
        .ncr-table tr:last-child td { border-bottom: 0; }
        .ncr-num { text-align: end !important; }
        .ncr-empty { padding: 2rem 1rem; text-align: center; color: var(--ncr-muted); font-size: .85rem; }
        .ncr-wide { grid-column: 1 / -1; }
    </style>

    <div class="ncr">
        <div class="ncr-periods" role="group" aria-label="{{ $t('period') }}">
            @foreach (\App\Filament\Pages\NotificationCosts::PERIODS as $period)
                <button type="button" class="ncr-period" wire:click="setPeriod({{ $period }})" aria-pressed="{{ $this->days === $period ? 'true' : 'false' }}">
                    {{ __('notifications.admin.costs.periods.'.$period) }}
                </button>
            @endforeach
        </div>

        <div class="ncr-stats">
            <div class="ncr-stat">
                <div class="ncr-stat-label">{{ $t('total_cost') }}</div>
                <div class="ncr-stat-value">{{ $money($totals['cost']) }}</div>
            </div>
            <div class="ncr-stat">
                <div class="ncr-stat-label">{{ $t('messages_sent') }}</div>
                <div class="ncr-stat-value">{{ number_format($totals['sent']) }}</div>
            </div>
            <div class="ncr-stat ncr-stat--good">
                <div class="ncr-stat-label">{{ $t('free_share') }}</div>
                <div class="ncr-stat-value">{{ $freeShare }}%</div>
            </div>
            <div class="ncr-stat {{ $totals['window_cost'] === 0 ? 'ncr-stat--good' : '' }}">
                <div class="ncr-stat-label">{{ $t('window_cost') }}</div>
                <div class="ncr-stat-value">{{ $money($totals['window_cost']) }}</div>
            </div>
        </div>

        <div class="ncr-grid">
            <section class="ncr-card">
                <h3>{{ $t('by_channel') }}</h3>
                <table class="ncr-table">
                    <thead>
                        <tr>
                            <th>{{ __('notifications.admin.log.fields.channel') }}</th>
                            <th class="ncr-num">{{ $t('sent') }}</th>
                            <th class="ncr-num">{{ $t('failed') }}</th>
                            <th class="ncr-num">{{ $t('skipped') }}</th>
                            <th class="ncr-num">{{ $t('cost') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($report['channels'] as $row)
                            <tr>
                                <td>{{ __('notifications.admin.channel.'.$row['channel']) }}</td>
                                <td class="ncr-num">{{ number_format($row['sent']) }}</td>
                                <td class="ncr-num">{{ number_format($row['failed']) }}</td>
                                <td class="ncr-num">{{ number_format($row['skipped']) }}</td>
                                <td class="ncr-num">{{ $money($row['cost']) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </section>

            <section class="ncr-card">
                <h3>{{ $t('by_category') }}</h3>
                <table class="ncr-table">
                    <thead>
                        <tr>
                            <th>{{ __('notifications.admin.log.fields.category') }}</th>
                            <th class="ncr-num">{{ $t('sent') }}</th>
                            <th class="ncr-num">{{ $t('cost') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($report['categories'] as $row)
                            <tr>
                                <td>{{ __('notifications.admin.category.'.$row['category']) }}</td>
                                <td class="ncr-num">{{ number_format($row['sent']) }}</td>
                                <td class="ncr-num">{{ $money($row['cost']) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </section>

            <section class="ncr-card ncr-wide">
                <h3>{{ $t('by_day') }}</h3>
                @if ($report['days'] === [])
                    <div class="ncr-empty">{{ $t('empty') }}</div>
                @else
                    <table class="ncr-table">
                        <thead>
                            <tr>
                                <th>{{ $t('day') }}</th>
                                <th class="ncr-num">{{ $t('sent') }}</th>
                                <th class="ncr-num">{{ $t('cost') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($report['days'] as $row)
                                <tr>
                                    <td>{{ $row['day'] }}</td>
                                    <td class="ncr-num">{{ number_format($row['sent']) }}</td>
                                    <td class="ncr-num">{{ $money($row['cost']) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                @endif
            </section>
        </div>
    </div>
</x-filament-panels::page>
