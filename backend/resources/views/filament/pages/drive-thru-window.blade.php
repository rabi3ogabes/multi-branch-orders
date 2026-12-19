{{--
    The drive-thru window screen. Polls every 5 seconds; refreshWindow()
    dispatches `drive-thru-chime` when a new car pulls in, and the Alpine
    island plays a two-note chime once staff have switched sound on
    (browsers only allow audio after a tap).
--}}
@php
    $branches = $this->branches();
    $sections = $this->sections();
    $today = $this->today();
    $t = fn (string $key, array $replace = []): string => __('drive_thru.window.'.$key, $replace);
@endphp

<x-filament-panels::page>
    <style>
        .dtw { --dtw-card: #fff; --dtw-line: rgb(0 0 0 / .08); --dtw-muted: rgb(87 83 78); --dtw-soft: rgb(245 245 244); --dtw-maroon: #8A1538; --dtw-gold: #D4A24E; --dtw-gold-soft: rgb(212 162 78 / .14); }
        .dark .dtw { --dtw-card: rgb(28 25 23); --dtw-line: rgb(255 255 255 / .09); --dtw-muted: rgb(168 162 158); --dtw-soft: rgb(41 37 36); --dtw-gold-soft: rgb(212 162 78 / .12); }
        .dtw-bar { display: flex; flex-wrap: wrap; align-items: center; gap: .75rem; }
        .dtw-select { min-width: 14rem; border-radius: .75rem; border: 1px solid var(--dtw-line); background: var(--dtw-card); padding: .5rem .85rem; font-weight: 600; }
        .dtw-pill { display: inline-flex; align-items: center; gap: .45rem; padding: .35rem .75rem; border-radius: 999px; font-size: .78rem; font-weight: 600; background: var(--dtw-card); border: 1px solid var(--dtw-line); }
        .dtw-pill i { width: .45rem; height: .45rem; border-radius: 999px; background: #16a34a; animation: dtw-pulse 2s ease-out infinite; }
        .dtw-sound { margin-inline-start: auto; cursor: pointer; }
        .dtw-stat { display: inline-flex; align-items: baseline; gap: .45rem; padding: .3rem .8rem; border-radius: .8rem; background: var(--dtw-card); border: 1px solid var(--dtw-line); }
        .dtw-stat-label { font-size: .72rem; color: var(--dtw-muted); }
        .dtw-stat-value { font-weight: 800; font-variant-numeric: tabular-nums; }
        .dtw-stat--slow .dtw-stat-value { color: #b91c1c; }
        .dark .dtw-stat--slow .dtw-stat-value { color: #f87171; }
        .dtw-sound[data-on="true"] { border-color: color-mix(in srgb, var(--dtw-gold) 60%, transparent); background: var(--dtw-gold-soft); }
        @keyframes dtw-pulse { 0% { box-shadow: 0 0 0 0 rgb(22 163 74 / .45); } 70% { box-shadow: 0 0 0 .45rem rgb(22 163 74 / 0); } 100% { box-shadow: 0 0 0 0 rgb(22 163 74 / 0); } }
        @media (prefers-reduced-motion: reduce) { .dtw-pill i { animation: none; } }
        .dtw-head { display: flex; align-items: center; gap: .55rem; font-size: .8rem; font-weight: 700; text-transform: uppercase; letter-spacing: .07em; color: var(--dtw-muted); margin: 1.5rem 0 .65rem; }
        .dtw-count { font-size: .72rem; padding: .08rem .55rem; border-radius: 999px; background: var(--dtw-soft); font-variant-numeric: tabular-nums; letter-spacing: 0; }
        .dtw-window { display: grid; gap: 1rem; grid-template-columns: repeat(auto-fill, minmax(19rem, 1fr)); }
        .dtw-cols { display: grid; gap: 1.25rem; }
        @media (min-width: 1100px) { .dtw-cols { grid-template-columns: repeat(3, minmax(0, 1fr)); } }
        .dtw-card { background: var(--dtw-card); border: 1px solid var(--dtw-line); border-radius: 1.1rem; padding: 1rem 1.1rem; display: flex; flex-direction: column; gap: .7rem; }
        .dtw-card + .dtw-card { margin-top: .65rem; }
        .dtw-window .dtw-card + .dtw-card { margin-top: 0; }
        .dtw-card--window { border: 2px solid var(--dtw-gold); background: linear-gradient(180deg, var(--dtw-gold-soft), transparent 55%), var(--dtw-card); box-shadow: 0 10px 30px -18px rgb(138 21 56 / .45); }
        .dtw-card--close { border-inline-start: 4px solid var(--dtw-gold); }
        .dtw-card--late { border-color: #dc2626; background: linear-gradient(180deg, rgb(220 38 38 / .08), transparent 55%), var(--dtw-card); }
        .dtw-wait--late { color: #b91c1c; display: inline-flex; align-items: center; gap: .3rem; }
        .dark .dtw-wait--late { color: #f87171; }
        .dtw-row { display: flex; align-items: center; gap: .6rem; flex-wrap: wrap; }
        .dtw-plate { display: inline-flex; align-items: stretch; border: 2px solid currentColor; border-radius: .55rem; overflow: hidden; font-family: ui-monospace, SFMono-Regular, Menlo, monospace; font-weight: 800; letter-spacing: .14em; direction: ltr; }
        .dtw-plate::before { content: ""; width: .55rem; background: var(--dtw-maroon); }
        .dtw-plate span { padding: .2rem .65rem; font-size: 1.25rem; }
        .dtw-card--window .dtw-plate span { font-size: 1.7rem; padding: .3rem .85rem; }
        .dtw-car { display: inline-flex; align-items: center; gap: .45rem; font-weight: 600; }
        .dtw-swatch { width: .95rem; height: .95rem; border-radius: 999px; border: 1px solid rgb(0 0 0 / .18); flex: none; }
        .dtw-lane { display: inline-flex; align-items: center; gap: .4rem; padding: .3rem .8rem; border-radius: 999px; font-weight: 800; background: var(--dtw-maroon); color: #fff; font-size: 1rem; }
        .dtw-lane--none { background: var(--dtw-soft); color: var(--dtw-muted); font-weight: 600; font-size: .8rem; }
        .dtw-meta { font-size: .8rem; color: var(--dtw-muted); display: flex; flex-wrap: wrap; gap: .35rem .9rem; align-items: center; }
        .dtw-code { font-family: ui-monospace, SFMono-Regular, Menlo, monospace; font-weight: 700; color: inherit; }
        .dtw-wait { font-weight: 700; color: var(--dtw-maroon); }
        .dark .dtw-wait { color: var(--dtw-gold); }
        .dtw-away { display: inline-flex; align-items: center; gap: .35rem; font-weight: 700; font-variant-numeric: tabular-nums; }
        .dtw-items { font-size: .85rem; line-height: 1.45; }
        .dtw-status { font-size: .72rem; font-weight: 700; padding: .12rem .55rem; border-radius: 999px; background: var(--dtw-soft); }
        .dtw-status--held { background: var(--dtw-gold-soft); color: #8a5a12; }
        .dark .dtw-status--held { color: var(--dtw-gold); }
        .dtw-status--ready { background: rgb(22 163 74 / .14); color: #15803d; }
        .dark .dtw-status--ready { color: #4ade80; }
        .dtw-actions { display: flex; gap: .5rem; margin-top: .15rem; }
        .dtw-empty { font-size: .85rem; color: var(--dtw-muted); padding: .9rem 1rem; border: 1px dashed var(--dtw-line); border-radius: 1rem; }
    </style>

    <div
        class="dtw"
        wire:poll.5s="refreshWindow"
        x-data="{
            sound: false,
            ctx: null,
            enable() {
                this.ctx = this.ctx || new (window.AudioContext || window.webkitAudioContext)();
                this.ctx.resume();
                this.sound = true;
                this.chime();
            },
            chime() {
                if (! this.sound || ! this.ctx) return;
                const start = this.ctx.currentTime;
                [[880, 0], [1318.5, 0.18]].forEach(([frequency, delay]) => {
                    const tone = this.ctx.createOscillator();
                    const gain = this.ctx.createGain();
                    tone.type = 'sine';
                    tone.frequency.value = frequency;
                    gain.gain.setValueAtTime(0.0001, start + delay);
                    gain.gain.exponentialRampToValueAtTime(0.25, start + delay + 0.02);
                    gain.gain.exponentialRampToValueAtTime(0.0001, start + delay + 0.6);
                    tone.connect(gain).connect(this.ctx.destination);
                    tone.start(start + delay);
                    tone.stop(start + delay + 0.65);
                });
            },
        }"
        x-on:drive-thru-chime.window="chime()"
    >
        @if ($branches === [])
            <div class="dtw-empty">
                <strong>{{ $t('no_branch') }}</strong><br>{{ $t('no_branch_body') }}
            </div>
        @else
            <div class="dtw-bar">
                @if (count($branches) > 1)
                    <label class="sr-only" for="dtw-branch">{{ $t('branch') }}</label>
                    <select id="dtw-branch" class="dtw-select" wire:model.live="branchId">
                        @foreach ($branches as $id => $name)
                            <option value="{{ $id }}">{{ $name }}</option>
                        @endforeach
                    </select>
                @else
                    <span class="dtw-pill" style="font-size: .9rem">{{ reset($branches) }}</span>
                @endif
                <span class="dtw-pill"><i aria-hidden="true"></i>{{ $t('live') }}</span>
                <span class="dtw-stat">
                    <span class="dtw-stat-label">{{ $t('served_today') }}</span>
                    <span class="dtw-stat-value">{{ $today['served'] }}</span>
                </span>
                <span class="dtw-stat {{ $today['slow'] ? 'dtw-stat--slow' : '' }}">
                    <span class="dtw-stat-label">{{ $t('average_wait') }}</span>
                    <span class="dtw-stat-value">{{ $today['average_wait'] ?? $t('no_wait_yet') }}</span>
                </span>
                <button type="button" class="dtw-pill dtw-sound" x-on:click="enable()" x-bind:data-on="sound ? 'true' : 'false'">
                    <x-filament::icon icon="heroicon-m-bell-alert" class="h-4 w-4" />
                    <span x-text="sound ? @js($t('sound_on')) : @js($t('sound_off'))">{{ $t('sound_off') }}</span>
                </button>
            </div>

            {{-- At the window: big cards, longest wait first. --}}
            <div class="dtw-head">
                <x-filament::icon icon="heroicon-m-hand-raised" class="h-4 w-4" />
                {{ $t('sections.window') }}
                <span class="dtw-count">{{ count($sections['window']) }}</span>
            </div>
            @if ($sections['window'] === [])
                <div class="dtw-empty">{{ $t('empty.window') }}</div>
            @else
                <div class="dtw-window">
                    @foreach ($sections['window'] as $car)
                        @include('filament.pages.partials.drive-thru-car', ['car' => $car, 'kind' => 'window'])
                    @endforeach
                </div>
            @endif

            <div class="dtw-cols">
                @foreach (['close' => 'heroicon-m-map-pin', 'coming' => 'heroicon-m-paper-airplane', 'ordered' => 'heroicon-m-receipt-percent'] as $section => $icon)
                    <section>
                        <div class="dtw-head">
                            <x-filament::icon :icon="$icon" class="h-4 w-4" />
                            {{ $t('sections.'.$section) }}
                            <span class="dtw-count">{{ count($sections[$section]) }}</span>
                        </div>
                        @forelse ($sections[$section] as $car)
                            @include('filament.pages.partials.drive-thru-car', ['car' => $car, 'kind' => $section])
                        @empty
                            <div class="dtw-empty">{{ $t('empty.'.$section) }}</div>
                        @endforelse
                    </section>
                @endforeach
            </div>
        @endif
    </div>
</x-filament-panels::page>
