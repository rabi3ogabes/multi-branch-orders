{{--
    Reports. The filter bar and the switcher drive Livewire properties kept
    in the URL; the table renders any report of the catalog from its
    columns, so every report looks and reads the same. Numbers are tabular
    so columns align; bars are plain CSS (no chart library to load).
--}}
@php
    $result = $this->result();
    $cards = $this->cards();
    $bars = $this->bars();
    $active = $this->activePreset();
    $days = $result->filter->days();
@endphp

<x-filament-panels::page>
    <style>
        .rpt { --rpt-card: #fff; --rpt-line: rgb(0 0 0 / .08); --rpt-muted: rgb(87 83 78); --rpt-soft: rgb(245 245 244); --rpt-accent: rgb(var(--primary-500, 245 158 11)); }
        .dark .rpt { --rpt-card: rgb(28 25 23); --rpt-line: rgb(255 255 255 / .09); --rpt-muted: rgb(168 162 158); --rpt-soft: rgb(41 37 36); }
        .rpt-bar { display: flex; flex-wrap: wrap; gap: .75rem; align-items: end; padding: 1rem; background: var(--rpt-card); border: 1px solid var(--rpt-line); border-radius: 1rem; }
        .rpt-pills { display: inline-flex; flex-wrap: wrap; gap: .25rem; padding: .25rem; border-radius: 999px; background: var(--rpt-soft); border: 1px solid var(--rpt-line); }
        .rpt-pill { font-size: .8rem; font-weight: 600; padding: .4rem .9rem; border-radius: 999px; color: var(--rpt-muted); transition: background-color .2s ease-out, color .2s ease-out, box-shadow .2s ease-out; min-height: 2rem; }
        .rpt-pill:hover { color: inherit; }
        .rpt-pill[aria-pressed="true"] { background: var(--rpt-card); color: inherit; box-shadow: 0 1px 2px rgb(0 0 0 / .08); }
        .rpt-field { display: flex; flex-direction: column; gap: .3rem; font-size: .72rem; font-weight: 600; letter-spacing: .02em; color: var(--rpt-muted); }
        .rpt-field input, .rpt-field select { font-size: .85rem; font-weight: 500; color: inherit; background: var(--rpt-card); border: 1px solid var(--rpt-line); border-radius: .6rem; padding: .45rem .7rem; min-height: 2.4rem; min-width: 9rem; }
        .rpt-cards { display: grid; gap: .75rem; grid-template-columns: repeat(2, minmax(0, 1fr)); margin-top: 1rem; }
        @media (min-width: 768px) { .rpt-cards { grid-template-columns: repeat(3, minmax(0, 1fr)); } }
        @media (min-width: 1280px) { .rpt-cards { grid-template-columns: repeat(6, minmax(0, 1fr)); } }
        .rpt-card { background: var(--rpt-card); border: 1px solid var(--rpt-line); border-radius: .9rem; padding: .9rem 1rem; }
        .rpt-card-label { font-size: .72rem; letter-spacing: .02em; color: var(--rpt-muted); }
        .rpt-card-value { font-size: 1.45rem; font-weight: 700; line-height: 1.2; font-variant-numeric: tabular-nums; margin-top: .2rem; }
        .rpt-delta { font-size: .72rem; font-weight: 600; font-variant-numeric: tabular-nums; margin-top: .25rem; color: var(--rpt-muted); }
        .rpt-delta--up { color: #16a34a; }
        .rpt-delta--down { color: #dc2626; }
        .rpt-switch { margin-top: 1.25rem; display: grid; gap: .6rem; }
        @media (min-width: 1024px) { .rpt-switch { grid-template-columns: repeat(4, minmax(0, 1fr)); } }
        .rpt-group { background: var(--rpt-card); border: 1px solid var(--rpt-line); border-radius: .9rem; padding: .6rem; }
        .rpt-group h4 { font-size: .68rem; font-weight: 700; text-transform: uppercase; letter-spacing: .08em; color: var(--rpt-muted); padding: .2rem .45rem .45rem; }
        .rpt-tab { display: block; width: 100%; text-align: start; font-size: .83rem; padding: .45rem .55rem; border-radius: .55rem; color: var(--rpt-muted); transition: background-color .2s ease-out, color .2s ease-out; }
        .rpt-tab:hover { background: var(--rpt-soft); color: inherit; }
        .rpt-tab[aria-current="true"] { background: var(--rpt-soft); color: inherit; font-weight: 600; box-shadow: inset 3px 0 0 var(--rpt-accent); }
        [dir="rtl"] .rpt-tab[aria-current="true"] { box-shadow: inset -3px 0 0 var(--rpt-accent); }
        .rpt-panel { margin-top: 1rem; background: var(--rpt-card); border: 1px solid var(--rpt-line); border-radius: 1rem; overflow: hidden; }
        .rpt-head { padding: 1.1rem 1.2rem .6rem; }
        .rpt-head h2 { font-size: 1.1rem; font-weight: 700; }
        .rpt-head p { font-size: .83rem; color: var(--rpt-muted); margin-top: .25rem; max-width: 60rem; }
        .rpt-meta { font-size: .72rem; color: var(--rpt-muted); margin-top: .4rem; font-variant-numeric: tabular-nums; }
        .rpt-chart { display: grid; gap: .4rem; padding: .4rem 1.2rem 1rem; }
        .rpt-chart-row { display: grid; grid-template-columns: minmax(6rem, 12rem) 1fr minmax(4.5rem, auto); gap: .75rem; align-items: center; font-size: .78rem; }
        .rpt-chart-label { white-space: nowrap; overflow: hidden; text-overflow: ellipsis; color: var(--rpt-muted); }
        .rpt-track { height: .55rem; border-radius: 999px; background: var(--rpt-soft); overflow: hidden; }
        .rpt-fill { height: 100%; border-radius: 999px; background: var(--rpt-accent); transition: width .3s ease-out; }
        .rpt-chart-value { text-align: end; font-variant-numeric: tabular-nums; font-weight: 600; }
        .rpt-scroll { overflow-x: auto; border-top: 1px solid var(--rpt-line); }
        .rpt-table { width: 100%; font-size: .84rem; border-collapse: collapse; }
        .rpt-table th { text-align: start; font-weight: 600; font-size: .7rem; letter-spacing: .02em; color: var(--rpt-muted); padding: .6rem 1rem; border-bottom: 1px solid var(--rpt-line); white-space: nowrap; position: sticky; top: 0; background: var(--rpt-card); }
        .rpt-table td { padding: .55rem 1rem; border-bottom: 1px solid var(--rpt-line); font-variant-numeric: tabular-nums; white-space: nowrap; }
        .rpt-table tbody tr:hover td { background: var(--rpt-soft); }
        .rpt-table tfoot td { font-weight: 700; border-top: 1px solid var(--rpt-line); border-bottom: 0; background: var(--rpt-soft); }
        .rpt-num { text-align: end !important; }
        .rpt-state { display: inline-block; font-size: .7rem; font-weight: 700; padding: .15rem .55rem; border-radius: 999px; background: var(--rpt-soft); }
        .rpt-state--met { color: #15803d; background: rgb(22 163 74 / .12); }
        .rpt-state--missed { color: #b91c1c; background: rgb(220 38 38 / .12); }
        .rpt-empty { padding: 3rem 1rem; text-align: center; color: var(--rpt-muted); font-size: .88rem; }
        .rpt-loading { opacity: .55; transition: opacity .2s ease-out; }
    </style>

    <div class="rpt" wire:loading.class="rpt-loading" wire:target="preset,showReport,from,to,brand,branch,channel,type">
        <div class="rpt-bar">
            <div class="rpt-pills" role="group" aria-label="{{ __('reports.page.from') }}">
                @foreach (\App\Filament\Pages\Reports::PRESETS as $preset)
                    <button type="button" class="rpt-pill" wire:click="preset('{{ $preset }}')" aria-pressed="{{ $active === $preset ? 'true' : 'false' }}">
                        {{ __('reports.page.presets.'.$preset) }}
                    </button>
                @endforeach
            </div>

            <label class="rpt-field">{{ __('reports.page.from') }}
                <input type="date" wire:model.live="from" max="{{ $this->to }}">
            </label>
            <label class="rpt-field">{{ __('reports.page.to') }}
                <input type="date" wire:model.live="to" min="{{ $this->from }}">
            </label>

            @php $brands = $this->brandOptions(); @endphp
            @if (count($brands) > 1)
                <label class="rpt-field">{{ __('reports.page.brand') }}
                    <select wire:model.live="brand">
                        <option value="">{{ __('reports.page.all_brands') }}</option>
                        @foreach ($brands as $id => $name)
                            <option value="{{ $id }}">{{ $name }}</option>
                        @endforeach
                    </select>
                </label>
            @endif

            @php $branches = $this->branchOptions(); @endphp
            @if (count($branches) > 1 || $this->branch !== '')
                <label class="rpt-field">{{ __('reports.page.branch') }}
                    <select wire:model.live="branch">
                        <option value="">{{ __('reports.page.all_branches') }}</option>
                        @foreach ($branches as $id => $name)
                            <option value="{{ $id }}">{{ $name }}</option>
                        @endforeach
                    </select>
                </label>
            @endif

            <label class="rpt-field">{{ __('reports.page.channel') }}
                <select wire:model.live="channel">
                    <option value="">{{ __('reports.page.all_channels') }}</option>
                    @foreach ($this->channelOptions() as $value => $label)
                        <option value="{{ $value }}">{{ $label }}</option>
                    @endforeach
                </select>
            </label>
            <label class="rpt-field">{{ __('reports.page.type') }}
                <select wire:model.live="type">
                    <option value="">{{ __('reports.page.all_types') }}</option>
                    @foreach ($this->typeOptions() as $value => $label)
                        <option value="{{ $value }}">{{ $label }}</option>
                    @endforeach
                </select>
            </label>
        </div>

        <div class="rpt-cards">
            @foreach ($cards as $card)
                @php
                    $direction = $card['delta'] === null || $card['delta'] == 0 ? null : (($card['delta'] > 0) === $card['good'] ? 'up' : 'down');
                @endphp
                <div class="rpt-card">
                    <div class="rpt-card-label">{{ __('reports.page.cards.'.$card['key']) }}</div>
                    <div class="rpt-card-value">{{ $card['value'] }}</div>
                    <div class="rpt-delta {{ $direction ? 'rpt-delta--'.$direction : '' }}">
                        @if ($card['delta'] !== null)
                            {{ $card['delta'] > 0 ? '▲' : ($card['delta'] < 0 ? '▼' : '•') }} {{ number_format(abs($card['delta']), 1) }}%
                        @else
                            —
                        @endif
                        <span>· {{ __('reports.page.vs_previous', ['days' => $days]) }}</span>
                    </div>
                </div>
            @endforeach
        </div>

        <nav class="rpt-switch" aria-label="{{ __('reports.page.title') }}">
            @foreach (\App\Domain\Analytics\Reports\ReportCatalog::GROUPS as $group => $reports)
                <div class="rpt-group">
                    <h4>{{ __('reports.groups.'.$group) }}</h4>
                    @foreach (array_keys($reports) as $key)
                        <button type="button" class="rpt-tab" wire:click="showReport('{{ $key }}')" aria-current="{{ $this->report === $key ? 'true' : 'false' }}">
                            {{ __('reports.reports.'.$key.'.title') }}
                        </button>
                    @endforeach
                </div>
            @endforeach
        </nav>

        <section class="rpt-panel">
            <header class="rpt-head">
                <h2>{{ $result->title() }}</h2>
                <p>{{ $result->description() }}</p>
                <div class="rpt-meta">
                    {{ $result->filter->from }} → {{ $result->filter->to }} · {{ __('reports.page.rows', ['count' => count($result->rows)]) }} · {{ $result->currency }}
                </div>
            </header>

            @if ($bars !== [] && collect($bars)->sum('value') > 0)
                <div class="rpt-chart" aria-hidden="true">
                    @foreach ($bars as $bar)
                        <div class="rpt-chart-row">
                            <span class="rpt-chart-label" title="{{ $bar['label'] }}">{{ $bar['label'] }}</span>
                            <span class="rpt-track"><span class="rpt-fill" style="width: {{ $bar['width'] }}%"></span></span>
                            <span class="rpt-chart-value">{{ $bar['display'] }}</span>
                        </div>
                    @endforeach
                </div>
            @endif

            @if ($result->rows === [])
                <div class="rpt-empty">{{ __('reports.page.empty') }}</div>
            @else
                <div class="rpt-scroll">
                    <table class="rpt-table">
                        <thead>
                            <tr>
                                @foreach ($result->columns as $column)
                                    <th class="{{ $column->type->isNumeric() ? 'rpt-num' : '' }}" scope="col">{{ $column->label() }}</th>
                                @endforeach
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($result->rows as $row)
                                <tr>
                                    @foreach ($result->columns as $column)
                                        <td class="{{ $column->type->isNumeric() ? 'rpt-num' : '' }}">
                                            @if ($column->key === 'status' && isset($row['state']))
                                                <span class="rpt-state rpt-state--{{ $row['state'] }}">{{ $row[$column->key] }}</span>
                                            @else
                                                {{ $this->display($column, $row[$column->key] ?? null, $result->currency) }}
                                            @endif
                                        </td>
                                    @endforeach
                                </tr>
                            @endforeach
                        </tbody>
                        @if ($result->totals !== null)
                            <tfoot>
                                <tr>
                                    @foreach ($result->columns as $column)
                                        <td class="{{ $column->type->isNumeric() ? 'rpt-num' : '' }}">
                                            @php $total = $result->totals[$column->key] ?? null; @endphp
                                            {{ $total === null ? '' : $this->display($column, $total, $result->currency) }}
                                        </td>
                                    @endforeach
                                </tr>
                            </tfoot>
                        @endif
                    </table>
                </div>
            @endif
        </section>
    </div>
</x-filament-panels::page>
