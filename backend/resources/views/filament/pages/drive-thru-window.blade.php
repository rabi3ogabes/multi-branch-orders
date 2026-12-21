{{--
    The drive-thru window screen, built for a screen at the window:

    1. A maroon command bar: the branch, a live clock in the branch's time,
       the sound switch, and today's numbers (cars at the window, close by,
       on the way, served today, average wait against the branch's target).
    2. The stage: one column per lane, the car in it with its plate as big
       as staff need it from the window. A free lane says so. Cars that
       checked in without a lane get their own column.
    3. The approach board: close by, on the way, ordered, nearest first.

    Polls every 5 seconds; refreshWindow() dispatches `drive-thru-chime` when
    a new car pulls in, and the Alpine island plays a two-note chime once
    staff have switched sound on (browsers only allow audio after a tap).
--}}
@php
    $branches = $this->branches();
    $sections = $this->sections();
    $today = $this->today();
    $lanes = $this->lanes();
    $target = $this->waitTarget();
    $t = fn (string $key, array $replace = []): string => __('drive_thru.window.'.$key, $replace);

    // The stage: the branch's lanes in order, then cars without a lane.
    $byLane = [];
    $unlaned = [];
    foreach ($sections['window'] as $car) {
        $number = $car['lane_number'];
        if ($number !== null && $number >= 1 && $number <= count($lanes)) {
            $byLane[$number][] = $car;
        } else {
            $unlaned[] = $car;
        }
    }
@endphp

<x-filament-panels::page>
    <style>
        .dtw { --dtw-card: #fff; --dtw-line: rgb(28 25 23 / .08); --dtw-line-strong: rgb(28 25 23 / .14); --dtw-muted: rgb(108 100 94); --dtw-soft: rgb(247 244 240); --dtw-maroon: #8A1538; --dtw-maroon-deep: #5A0D25; --dtw-gold: #D4A24E; --dtw-gold-soft: rgb(212 162 78 / .14); --dtw-ok: #15803d; --dtw-late: #b91c1c; --dtw-shadow: 0 1px 2px rgb(28 25 23 / .04), 0 12px 32px -20px rgb(28 25 23 / .28); }
        .dark .dtw { --dtw-card: rgb(30 27 25); --dtw-line: rgb(255 255 255 / .08); --dtw-line-strong: rgb(255 255 255 / .14); --dtw-muted: rgb(168 162 158); --dtw-soft: rgb(41 37 36); --dtw-gold-soft: rgb(212 162 78 / .12); --dtw-ok: #4ade80; --dtw-late: #f87171; --dtw-shadow: 0 1px 2px rgb(0 0 0 / .3), 0 12px 32px -20px rgb(0 0 0 / .6); }
        .dtw { display: flex; flex-direction: column; gap: 1.5rem; }

        /* 1. Command bar */
        .dtw-command { position: relative; overflow: hidden; border-radius: 1.5rem; padding: 1.25rem 1.4rem 1.4rem; color: #fff; background: radial-gradient(120% 140% at 100% 0%, rgb(212 162 78 / .22), transparent 45%), linear-gradient(135deg, var(--dtw-maroon) 0%, var(--dtw-maroon-deep) 100%); box-shadow: 0 18px 40px -24px rgb(90 13 37 / .7); }
        .dtw-command::after { content: ""; position: absolute; inset: auto -2rem -3.5rem auto; width: 14rem; height: 14rem; border-radius: 999px; border: 1px solid rgb(212 162 78 / .25); box-shadow: 0 0 0 1.5rem rgb(212 162 78 / .05), 0 0 0 3rem rgb(212 162 78 / .03); pointer-events: none; }
        .dtw-top { position: relative; z-index: 1; display: flex; flex-wrap: wrap; align-items: center; gap: .75rem 1rem; }
        .dtw-branch { display: flex; align-items: center; gap: .6rem; min-width: 0; }
        .dtw-branch-name { font-size: 1.35rem; font-weight: 800; letter-spacing: -.01em; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
        .dtw-select { appearance: none; border-radius: .85rem; border: 1px solid rgb(255 255 255 / .22); background: rgb(255 255 255 / .1) url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 20 20' fill='%23fff'%3E%3Cpath fill-rule='evenodd' d='M5.2 7.2a.75.75 0 0 1 1.06 0L10 10.94l3.74-3.74a.75.75 0 1 1 1.06 1.06l-4.27 4.27a.75.75 0 0 1-1.06 0L5.2 8.26a.75.75 0 0 1 0-1.06Z' clip-rule='evenodd'/%3E%3C/svg%3E") no-repeat; background-size: 1.1rem; background-position: right .7rem center; padding: .5rem 2.2rem .5rem .9rem; font-size: 1.1rem; font-weight: 800; color: #fff; min-width: 12rem; }
        [dir="rtl"] .dtw-select { background-position: left .7rem center; padding: .5rem .9rem .5rem 2.2rem; }
        .dtw-select:focus-visible { outline: 2px solid var(--dtw-gold); outline-offset: 2px; }
        .dtw-select option { color: #1c1917; }
        .dtw-live { display: inline-flex; align-items: center; gap: .45rem; padding: .28rem .7rem; border-radius: 999px; font-size: .75rem; font-weight: 700; background: rgb(255 255 255 / .1); border: 1px solid rgb(255 255 255 / .16); }
        .dtw-live i { width: .45rem; height: .45rem; border-radius: 999px; background: #4ade80; animation: dtw-pulse 2s ease-out infinite; }
        .dtw-clock { margin-inline-start: auto; text-align: end; line-height: 1.1; }
        .dtw-clock-time { font-size: 1.6rem; font-weight: 800; font-variant-numeric: tabular-nums; letter-spacing: .02em; }
        .dtw-clock-label { font-size: .7rem; opacity: .7; }
        .dtw-sound { display: inline-flex; align-items: center; gap: .45rem; padding: .5rem .9rem; border-radius: 999px; font-size: .8rem; font-weight: 700; cursor: pointer; color: #fff; background: rgb(255 255 255 / .1); border: 1px solid rgb(255 255 255 / .22); transition: background .2s, border-color .2s, color .2s; }
        .dtw-sound:hover { background: rgb(255 255 255 / .16); }
        .dtw-sound:focus-visible { outline: 2px solid var(--dtw-gold); outline-offset: 2px; }
        .dtw-sound[data-on="true"] { background: var(--dtw-gold); border-color: var(--dtw-gold); color: #3b0a19; }
        @keyframes dtw-pulse { 0% { box-shadow: 0 0 0 0 rgb(74 222 128 / .5); } 70% { box-shadow: 0 0 0 .45rem rgb(74 222 128 / 0); } 100% { box-shadow: 0 0 0 0 rgb(74 222 128 / 0); } }
        .dtw-kpis { position: relative; z-index: 1; margin-top: 1.15rem; display: grid; gap: .65rem; grid-template-columns: repeat(2, minmax(0, 1fr)); }
        @media (min-width: 720px) { .dtw-kpis { grid-template-columns: repeat(5, minmax(0, 1fr)); } }
        .dtw-kpi { border-radius: 1rem; padding: .7rem .9rem; background: rgb(255 255 255 / .08); border: 1px solid rgb(255 255 255 / .12); display: flex; flex-direction: column; gap: .15rem; min-width: 0; }
        .dtw-kpi-label { font-size: .72rem; font-weight: 600; opacity: .75; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
        .dtw-kpi-value { font-size: 1.6rem; font-weight: 800; font-variant-numeric: tabular-nums; line-height: 1.1; }
        .dtw-kpi-note { font-size: .7rem; opacity: .7; }
        .dtw-kpi--window { background: var(--dtw-gold); border-color: var(--dtw-gold); color: #3b0a19; }
        .dtw-kpi--window .dtw-kpi-label { opacity: .85; }
        .dtw-kpi--slow { background: rgb(220 38 38 / .28); border-color: rgb(252 165 165 / .5); }

        /* Section heads */
        .dtw-head { display: flex; align-items: flex-end; justify-content: space-between; gap: 1rem; margin-bottom: .85rem; }
        .dtw-head h2 { font-size: 1.25rem; font-weight: 800; letter-spacing: -.01em; display: flex; align-items: center; gap: .5rem; }
        .dtw-head p { font-size: .85rem; color: var(--dtw-muted); margin-top: .15rem; }
        .dtw-count { font-size: .72rem; font-weight: 700; min-width: 1.5rem; text-align: center; padding: .1rem .5rem; border-radius: 999px; background: var(--dtw-soft); color: var(--dtw-muted); font-variant-numeric: tabular-nums; }

        /* 2. Stage: lanes */
        .dtw-lanes { display: grid; gap: 1rem; grid-template-columns: repeat(auto-fit, minmax(18rem, 1fr)); }
        .dtw-lane { border-radius: 1.35rem; padding: .85rem; background: var(--dtw-soft); border: 1px solid var(--dtw-line); display: flex; flex-direction: column; gap: .75rem; min-height: 13rem; }
        .dtw-lane-head { display: flex; align-items: center; justify-content: space-between; gap: .5rem; padding: 0 .25rem; }
        .dtw-lane-name { display: inline-flex; align-items: center; gap: .5rem; font-weight: 800; font-size: 1rem; }
        .dtw-lane-badge { display: inline-grid; place-items: center; width: 1.9rem; height: 1.9rem; border-radius: .6rem; background: var(--dtw-maroon); color: #fff; font-weight: 800; font-size: .9rem; font-variant-numeric: tabular-nums; }
        .dtw-lane--none .dtw-lane-badge { background: var(--dtw-line-strong); color: var(--dtw-muted); }
        .dtw-lane-state { font-size: .72rem; font-weight: 700; padding: .15rem .6rem; border-radius: 999px; }
        .dtw-lane-state--free { color: var(--dtw-ok); background: rgb(22 163 74 / .12); }
        .dtw-lane-state--busy { color: #8a5a12; background: var(--dtw-gold-soft); }
        .dark .dtw-lane-state--busy { color: var(--dtw-gold); }
        .dtw-free { flex: 1; display: grid; place-items: center; text-align: center; border-radius: 1rem; border: 1.5px dashed var(--dtw-line-strong); color: var(--dtw-muted); font-size: .85rem; padding: 1.5rem 1rem; background: repeating-linear-gradient(to bottom, var(--dtw-line-strong) 0 14px, transparent 14px 28px) center / 3px 100% no-repeat; }
        .dtw-free span { background: var(--dtw-soft); padding: .2rem .7rem; border-radius: 999px; }

        /* 3. Approach board */
        .dtw-board { display: grid; gap: 1rem; }
        @media (min-width: 1100px) { .dtw-board { grid-template-columns: repeat(3, minmax(0, 1fr)); } }
        .dtw-col { border-radius: 1.35rem; background: var(--dtw-soft); border: 1px solid var(--dtw-line); padding: .85rem; display: flex; flex-direction: column; gap: .65rem; }
        .dtw-col-head { display: flex; align-items: center; gap: .55rem; padding: .1rem .25rem .25rem; font-size: .85rem; font-weight: 800; }
        .dtw-step { display: inline-grid; place-items: center; width: 1.7rem; height: 1.7rem; border-radius: .55rem; background: var(--dtw-card); border: 1px solid var(--dtw-line); color: var(--dtw-maroon); }
        .dark .dtw-step { color: var(--dtw-gold); }
        .dtw-col--close .dtw-step { background: var(--dtw-gold); border-color: var(--dtw-gold); color: #3b0a19; }
        .dtw-col-head .dtw-count { margin-inline-start: auto; background: var(--dtw-card); }
        .dtw-empty { font-size: .82rem; color: var(--dtw-muted); text-align: center; padding: 1.4rem 1rem; border-radius: 1rem; border: 1.5px dashed var(--dtw-line-strong); }

        /* Car card */
        .dtw-card { position: relative; background: var(--dtw-card); border: 1px solid var(--dtw-line); border-radius: 1.1rem; padding: .95rem 1rem; display: flex; flex-direction: column; gap: .7rem; box-shadow: var(--dtw-shadow); animation: dtw-in .35s cubic-bezier(.2, .8, .2, 1) both; }
        .dtw-card--window { padding: 1.1rem; border-color: color-mix(in srgb, var(--dtw-gold) 55%, transparent); }
        .dtw-card--close::before { content: ""; position: absolute; inset-block: .9rem; inset-inline-start: 0; width: 3px; border-radius: 3px; background: var(--dtw-gold); }
        .dtw-card--late { border-color: color-mix(in srgb, var(--dtw-late) 60%, transparent); box-shadow: 0 0 0 3px rgb(220 38 38 / .12), var(--dtw-shadow); }
        @keyframes dtw-in { from { opacity: 0; transform: translateY(6px); } to { opacity: 1; transform: none; } }
        .dtw-row { display: flex; align-items: center; justify-content: space-between; gap: .6rem; flex-wrap: wrap; }
        .dtw-plate { display: inline-flex; align-items: stretch; border-radius: .5rem; overflow: hidden; background: #fff; color: #111; border: 2px solid #1c1917; font-weight: 800; direction: ltr; }
        .dtw-plate-band { display: flex; flex-direction: column; align-items: center; justify-content: center; gap: .05rem; padding: 0 .4rem; background: var(--dtw-maroon); color: #fff; font-size: .5rem; letter-spacing: .08em; line-height: 1.05; }
        .dtw-plate-number { padding: .15rem .65rem; font-family: ui-monospace, SFMono-Regular, Menlo, monospace; font-size: 1.2rem; letter-spacing: .12em; font-variant-numeric: tabular-nums; }
        .dtw-card--window .dtw-plate-number { font-size: 1.85rem; padding: .25rem .9rem; }
        .dtw-card--window .dtw-plate-band { font-size: .6rem; padding: 0 .5rem; }
        .dtw-code { font-family: ui-monospace, SFMono-Regular, Menlo, monospace; font-size: .78rem; font-weight: 700; color: var(--dtw-muted); }
        .dtw-car { display: inline-flex; align-items: center; gap: .5rem; font-weight: 700; font-size: .92rem; }
        .dtw-car svg { width: 1.7rem; height: 1.7rem; flex: none; }
        .dtw-meta { font-size: .78rem; color: var(--dtw-muted); display: flex; flex-wrap: wrap; gap: .35rem .75rem; align-items: center; }
        .dtw-status { font-size: .72rem; font-weight: 700; padding: .14rem .6rem; border-radius: 999px; background: var(--dtw-soft); color: inherit; }
        .dtw-status--held { background: var(--dtw-gold-soft); color: #8a5a12; }
        .dark .dtw-status--held { color: var(--dtw-gold); }
        .dtw-status--ready { background: rgb(22 163 74 / .13); color: var(--dtw-ok); }
        .dtw-away { display: inline-flex; align-items: center; gap: .3rem; font-weight: 700; color: inherit; font-variant-numeric: tabular-nums; }
        .dtw-wait { display: flex; flex-direction: column; gap: .35rem; }
        .dtw-wait-row { display: flex; align-items: center; justify-content: space-between; gap: .5rem; font-size: .8rem; font-weight: 700; }
        .dtw-wait-row strong { display: inline-flex; align-items: center; gap: .3rem; font-size: .95rem; font-variant-numeric: tabular-nums; color: var(--dtw-maroon); }
        .dark .dtw-wait-row strong { color: var(--dtw-gold); }
        .dtw-wait--late .dtw-wait-row, .dtw-wait--late .dtw-wait-row strong { color: var(--dtw-late); }
        .dtw-bar-track { height: .35rem; border-radius: 999px; background: var(--dtw-soft); overflow: hidden; }
        .dtw-bar-fill { height: 100%; border-radius: inherit; background: linear-gradient(90deg, #16a34a, var(--dtw-gold)); transition: width .6s ease; }
        [dir="rtl"] .dtw-bar-fill { background: linear-gradient(270deg, #16a34a, var(--dtw-gold)); }
        .dtw-wait--late .dtw-bar-fill { background: var(--dtw-late); }
        .dtw-items { display: flex; flex-wrap: wrap; gap: .35rem; }
        .dtw-item { font-size: .78rem; padding: .2rem .55rem; border-radius: .55rem; background: var(--dtw-soft); border: 1px solid var(--dtw-line); }
        .dtw-actions { display: flex; }
        .dtw-actions > * { flex: 1; }
        @media (prefers-reduced-motion: reduce) { .dtw-live i, .dtw-card { animation: none; } .dtw-bar-fill { transition: none; } }
    </style>

    <div
        class="dtw"
        wire:poll.5s="refreshWindow"
        x-data="{
            sound: false,
            ctx: null,
            now: '',
            tick() {
                try {
                    this.now = new Intl.DateTimeFormat(document.documentElement.lang || undefined, { hour: '2-digit', minute: '2-digit', timeZone: @js($this->timezone()) }).format(new Date());
                } catch (e) {
                    this.now = new Date().toTimeString().slice(0, 5);
                }
            },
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
        x-init="tick(); setInterval(() => tick(), 15000)"
        x-on:drive-thru-chime.window="chime()"
    >
        @if ($branches === [])
            <div class="dtw-empty">
                <strong>{{ $t('no_branch') }}</strong><br>{{ $t('no_branch_body') }}
            </div>
        @else
            {{-- 1. Command bar --}}
            <section class="dtw-command" aria-label="{{ $t('branch') }}">
                <div class="dtw-top">
                    <div class="dtw-branch">
                        @if (count($branches) > 1)
                            <label class="sr-only" for="dtw-branch">{{ $t('branch') }}</label>
                            <select id="dtw-branch" class="dtw-select" wire:model.live="branchId">
                                @foreach ($branches as $id => $name)
                                    <option value="{{ $id }}">{{ $name }}</option>
                                @endforeach
                            </select>
                        @else
                            <span class="dtw-branch-name">{{ reset($branches) }}</span>
                        @endif
                        <span class="dtw-live"><i aria-hidden="true"></i>{{ $t('live') }}</span>
                    </div>
                    <button type="button" class="dtw-sound" x-on:click="enable()" x-bind:data-on="sound ? 'true' : 'false'" x-bind:aria-pressed="sound ? 'true' : 'false'">
                        <x-filament::icon icon="heroicon-m-bell-alert" class="h-4 w-4" />
                        <span x-text="sound ? @js($t('sound_on')) : @js($t('sound_off'))">{{ $t('sound_off') }}</span>
                    </button>
                    <div class="dtw-clock" x-show="now !== ''" x-cloak>
                        <div class="dtw-clock-time" x-text="now"></div>
                        <div class="dtw-clock-label">{{ $t('local_time') }}</div>
                    </div>
                </div>

                <div class="dtw-kpis">
                    <div class="dtw-kpi dtw-kpi--window">
                        <span class="dtw-kpi-label">{{ $t('kpi.window') }}</span>
                        <span class="dtw-kpi-value">{{ count($sections['window']) }}</span>
                    </div>
                    <div class="dtw-kpi">
                        <span class="dtw-kpi-label">{{ $t('kpi.close') }}</span>
                        <span class="dtw-kpi-value">{{ count($sections['close']) }}</span>
                    </div>
                    <div class="dtw-kpi">
                        <span class="dtw-kpi-label">{{ $t('kpi.coming') }}</span>
                        <span class="dtw-kpi-value">{{ count($sections['coming']) }}</span>
                    </div>
                    <div class="dtw-kpi">
                        <span class="dtw-kpi-label">{{ $t('served_today') }}</span>
                        <span class="dtw-kpi-value">{{ $today['served'] }}</span>
                    </div>
                    <div class="dtw-kpi {{ $today['slow'] ? 'dtw-kpi--slow' : '' }}">
                        <span class="dtw-kpi-label">{{ $t('average_wait') }}</span>
                        <span class="dtw-kpi-value">{{ $today['average_wait'] ?? $t('no_wait_yet') }}</span>
                        @if ($target !== null)
                            <span class="dtw-kpi-note">{{ $t('target', ['value' => $t('min', ['value' => $target])]) }}</span>
                        @endif
                    </div>
                </div>
            </section>

            {{-- 2. The stage: one column per lane. --}}
            <section aria-labelledby="dtw-stage">
                <div class="dtw-head">
                    <div>
                        <h2 id="dtw-stage">
                            <x-filament::icon icon="heroicon-m-hand-raised" class="h-5 w-5" />
                            {{ $t('stage') }}
                            <span class="dtw-count">{{ count($sections['window']) }}</span>
                        </h2>
                        <p>{{ $t('stage_hint') }}</p>
                    </div>
                </div>

                @if ($lanes === [] && $sections['window'] === [])
                    <div class="dtw-empty">{{ $t('empty.window') }}</div>
                @else
                    <div class="dtw-lanes">
                        @foreach ($lanes as $index => $laneName)
                            @php $cars = $byLane[$index + 1] ?? []; @endphp
                            <div class="dtw-lane" wire:key="dtw-lane-{{ $index + 1 }}">
                                <div class="dtw-lane-head">
                                    <span class="dtw-lane-name">
                                        <span class="dtw-lane-badge">{{ $index + 1 }}</span>
                                        {{ $laneName }}
                                    </span>
                                    @if ($cars === [])
                                        <span class="dtw-lane-state dtw-lane-state--free">{{ $t('lane_free') }}</span>
                                    @else
                                        <span class="dtw-lane-state dtw-lane-state--busy">{{ trans_choice('drive_thru.window.lane_busy', count($cars), ['count' => count($cars)]) }}</span>
                                    @endif
                                </div>
                                @forelse ($cars as $car)
                                    @include('filament.pages.partials.drive-thru-car', ['car' => $car, 'kind' => 'window'])
                                @empty
                                    <div class="dtw-free"><span>{{ $t('empty.window') }}</span></div>
                                @endforelse
                            </div>
                        @endforeach

                        @if ($unlaned !== [])
                            <div class="dtw-lane dtw-lane--none" wire:key="dtw-lane-none">
                                <div class="dtw-lane-head">
                                    <span class="dtw-lane-name">
                                        <span class="dtw-lane-badge">–</span>
                                        {{ $t('no_lane_column') }}
                                    </span>
                                    <span class="dtw-lane-state dtw-lane-state--busy">{{ trans_choice('drive_thru.window.lane_busy', count($unlaned), ['count' => count($unlaned)]) }}</span>
                                </div>
                                @foreach ($unlaned as $car)
                                    @include('filament.pages.partials.drive-thru-car', ['car' => $car, 'kind' => 'window'])
                                @endforeach
                            </div>
                        @endif
                    </div>
                @endif
            </section>

            {{-- 3. The approach board: nearest first. --}}
            <section aria-labelledby="dtw-approach">
                <div class="dtw-head">
                    <div>
                        <h2 id="dtw-approach">
                            <x-filament::icon icon="heroicon-m-map" class="h-5 w-5" />
                            {{ $t('approach') }}
                        </h2>
                        <p>{{ $t('approach_hint') }}</p>
                    </div>
                </div>
                <div class="dtw-board">
                    @foreach (['close' => 'heroicon-m-map-pin', 'coming' => 'heroicon-m-paper-airplane', 'ordered' => 'heroicon-m-receipt-percent'] as $section => $icon)
                        <div class="dtw-col dtw-col--{{ $section }}">
                            <div class="dtw-col-head">
                                <span class="dtw-step"><x-filament::icon :icon="$icon" class="h-4 w-4" /></span>
                                {{ $t('sections.'.$section) }}
                                <span class="dtw-count">{{ count($sections[$section]) }}</span>
                            </div>
                            @forelse ($sections[$section] as $car)
                                @include('filament.pages.partials.drive-thru-car', ['car' => $car, 'kind' => $section])
                            @empty
                                <div class="dtw-empty">{{ $t('empty.'.$section) }}</div>
                            @endforelse
                        </div>
                    @endforeach
                </div>
            </section>
        @endif
    </div>
</x-filament-panels::page>
