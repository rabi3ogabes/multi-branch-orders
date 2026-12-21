{{--
    My access: who this account is, where its role applies, which admin areas
    it can open (each a link), which it can ask HQ for, and its requests.
--}}
@php
    $role = $this->role();
    $scope = $this->scope();
    $sections = $this->sections();
    $requests = $this->requests();
    $hq = $this->isHq();
    $pending = $this->pendingForHq();
    $t = fn (string $key, array $replace = []) => __('admin_access.page.'.$key, $replace);
    $canCount = collect($sections)->sum(fn ($s) => count($s['can']));
    $askCount = collect($sections)->sum(fn ($s) => count($s['ask']));
@endphp

<x-filament-panels::page>
    @if ($this->inPanel)
        {{-- In the side panel: links open in the main window; the panel
             shows the title, so the page's own heading steps aside. --}}
        <base target="_top">
        <style>
            .fi-body { background: transparent; }
            .fi-page { padding: 1.1rem 1.1rem 2rem; }
            .fi-page .fi-header > div:first-child { display: none; }
            .fi-page .fi-header { justify-content: flex-end; }
        </style>
        <script>
            document.addEventListener('keydown', (event) => {
                const modalOpen = Array.from(document.querySelectorAll('.fi-modal-window')).some((el) => el.offsetParent !== null);
                if (event.key === 'Escape' && ! modalOpen && window.parent !== window) {
                    window.parent.postMessage('sufra-panel:close', location.origin);
                }
            });
        </script>
    @endif
    <style>
        .mya { --mya-card: #fff; --mya-line: rgb(0 0 0 / .08); --mya-muted: rgb(87 83 78); --mya-soft: rgb(250 248 246); --mya-ink: #8A1538; --mya-gold: #D4A24E; }
        .dark .mya { --mya-card: rgb(28 25 23); --mya-line: rgb(255 255 255 / .09); --mya-muted: rgb(168 162 158); --mya-soft: rgb(41 37 36); --mya-ink: #e7a3b5; }
        .mya-hero { position: relative; overflow: hidden; border-radius: 1.25rem; padding: 1.4rem 1.5rem; color: #fff;
            background: radial-gradient(120% 140% at 100% 0%, rgb(212 162 78 / .28), transparent 55%), linear-gradient(135deg, #8A1538, #5e0e26); }
        .mya-hero-role { display: inline-flex; align-items: center; gap: .4rem; font-size: .72rem; font-weight: 700; letter-spacing: .08em; text-transform: uppercase;
            padding: .3rem .7rem; border-radius: 999px; background: rgb(255 255 255 / .14); border: 1px solid rgb(255 255 255 / .22); }
        .mya-hero h2 { font-size: 1.45rem; font-weight: 700; margin-top: .7rem; line-height: 1.25; }
        .mya-hero p { color: rgb(255 255 255 / .82); font-size: .9rem; margin-top: .3rem; max-width: 46rem; }
        .mya-chips { display: flex; flex-wrap: wrap; gap: .4rem; margin-top: .9rem; }
        .mya-chip { font-size: .78rem; padding: .28rem .65rem; border-radius: 999px; background: rgb(255 255 255 / .12); border: 1px solid rgb(255 255 255 / .18); }
        .mya-stats { display: flex; gap: 1.5rem; margin-top: 1.1rem; }
        .mya-stat b { display: block; font-size: 1.5rem; font-weight: 700; font-variant-numeric: tabular-nums; line-height: 1.1; }
        .mya-stat span { font-size: .75rem; color: rgb(255 255 255 / .75); }
        .mya-banner { display: flex; align-items: center; justify-content: space-between; gap: 1rem; margin-top: 1rem; padding: .9rem 1.1rem; border-radius: 1rem;
            background: var(--mya-card); border: 1px solid var(--mya-line); }
        .mya-banner strong { font-weight: 600; }
        .mya-banner a { font-weight: 600; color: var(--mya-ink); white-space: nowrap; }
        .mya-grid { display: grid; gap: 1rem; margin-top: 1rem; }
        @media (min-width: 1024px) { .mya-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
        .mya-card { background: var(--mya-card); border: 1px solid var(--mya-line); border-radius: 1rem; overflow: hidden; }
        .mya-card h3 { font-size: .74rem; font-weight: 700; text-transform: uppercase; letter-spacing: .07em; color: var(--mya-muted); padding: .95rem 1.1rem .4rem; }
        .mya-row { display: flex; align-items: flex-start; gap: .75rem; padding: .7rem 1.1rem; border-top: 1px solid var(--mya-line); }
        .mya-row:first-of-type { border-top: 0; }
        .mya-icon { flex: none; width: 2.1rem; height: 2.1rem; border-radius: .7rem; display: grid; place-items: center; background: rgb(138 21 56 / .08); color: var(--mya-ink); }
        .mya-icon svg { width: 1.1rem; height: 1.1rem; }
        .mya-row--ask .mya-icon { background: var(--mya-soft); color: var(--mya-muted); }
        .mya-body { flex: 1; min-width: 0; }
        .mya-name { font-weight: 600; font-size: .9rem; }
        a.mya-name:hover { color: var(--mya-ink); }
        .mya-hint { font-size: .8rem; color: var(--mya-muted); margin-top: .1rem; line-height: 1.4; }
        .mya-tag { flex: none; align-self: center; font-size: .7rem; font-weight: 600; padding: .2rem .55rem; border-radius: 999px; }
        .mya-tag--yes { background: rgb(22 163 74 / .1); color: rgb(21 128 61); }
        .dark .mya-tag--yes { color: rgb(134 239 172); }
        .mya-tag--view { background: var(--mya-soft); color: var(--mya-muted); }
        .mya-side { flex: none; align-self: center; }
        .mya-sub { font-size: .7rem; font-weight: 700; letter-spacing: .06em; text-transform: uppercase; color: var(--mya-gold); padding: .7rem 1.1rem .2rem; border-top: 1px dashed var(--mya-line); }
        .mya-req { display: flex; gap: .75rem; align-items: flex-start; padding: .8rem 1.1rem; border-top: 1px solid var(--mya-line); }
        .mya-req:first-of-type { border-top: 0; }
        .mya-req-main { flex: 1; min-width: 0; }
        .mya-req-meta { font-size: .76rem; color: var(--mya-muted); margin-top: .15rem; }
        .mya-answer { margin-top: .45rem; font-size: .82rem; padding: .5rem .7rem; border-radius: .6rem; background: var(--mya-soft); border-inline-start: 3px solid var(--mya-gold); }
        .mya-empty { padding: 1.6rem 1.1rem; text-align: center; color: var(--mya-muted); font-size: .85rem; }
        .mya-foot { display: flex; justify-content: flex-end; padding: .6rem 1.1rem .9rem; }
        .mya-foot a { font-size: .82rem; font-weight: 600; color: var(--mya-ink); }
    </style>

    <div class="mya">
        <section class="mya-hero">
            <span class="mya-hero-role">
                <x-filament::icon icon="heroicon-m-shield-check" class="h-4 w-4" />
                {{ $role ? __('admin_users.roles.'.$role->value) : '—' }}
            </span>
            <h2>{{ $t($hq ? 'hero_hq' : 'hero', ['name' => auth()->user()->name]) }}</h2>
            <p>{{ $t($hq ? 'hero_hq_hint' : 'hero_hint') }}</p>

            @if ($scope['brands'] !== [] || $scope['branches'] !== [])
                <div class="mya-chips" aria-label="{{ $t('scope') }}">
                    @foreach ($scope['brands'] as $name)
                        <span class="mya-chip">{{ $name }}</span>
                    @endforeach
                    @foreach ($scope['branches'] as $name)
                        <span class="mya-chip">{{ $name }}</span>
                    @endforeach
                </div>
            @endif

            <div class="mya-stats">
                <div class="mya-stat"><b>{{ $canCount }}</b><span>{{ $t('stat_can') }}</span></div>
                @unless ($hq)
                    <div class="mya-stat"><b>{{ $askCount }}</b><span>{{ $t('stat_ask') }}</span></div>
                @endunless
            </div>
        </section>

        @if ($hq)
            <div class="mya-banner">
                <div>
                    <strong>{{ trans_choice('admin_access.page.hq_pending', $pending, ['count' => $pending]) }}</strong>
                    <div class="mya-hint">{{ $t('hq_pending_hint') }}</div>
                </div>
                <a href="{{ $this->requestsUrl() }}">{{ $t('open_requests') }} →</a>
            </div>
        @endif

        <div class="mya-grid">
            @foreach ($sections as $section)
                <div class="mya-card">
                    <h3>{{ $section['label'] }}</h3>
                    @foreach ($section['can'] as $capability)
                        <div class="mya-row">
                            <span class="mya-icon"><x-filament::icon :icon="$capability->icon()" /></span>
                            <div class="mya-body">
                                <a class="mya-name" href="{{ $capability->url() }}">{{ $capability->label() }}</a>
                                <div class="mya-hint">{{ $capability->hint() }}</div>
                            </div>
                            @if ($capability->viewOnly())
                                <span class="mya-tag mya-tag--view">{{ $t('view_only') }}</span>
                            @else
                                <span class="mya-tag mya-tag--yes">{{ $t('yours') }}</span>
                            @endif
                        </div>
                    @endforeach
                    @if ($section['ask'] !== [])
                        <div class="mya-sub">{{ $t('ask_title') }}</div>
                        @foreach ($section['ask'] as $capability)
                            <div class="mya-row mya-row--ask">
                                <span class="mya-icon"><x-filament::icon :icon="$capability->icon()" /></span>
                                <div class="mya-body">
                                    <div class="mya-name">{{ $capability->label() }}</div>
                                    <div class="mya-hint">{{ $capability->hint() }}</div>
                                </div>
                                <span class="mya-side">{{ ($this->askAction)(['capability' => $capability->key]) }}</span>
                            </div>
                        @endforeach
                    @endif
                </div>
            @endforeach

            @unless ($hq)
                <div class="mya-card">
                    <h3>{{ $t('my_requests') }}</h3>
                    @forelse ($requests as $request)
                        <div class="mya-req">
                            <div class="mya-req-main">
                                <div class="mya-name">{{ $request->subject }}</div>
                                <div class="mya-req-meta">
                                    {{ $request->type->label() }}
                                    @if ($request->scopeLabel()) · {{ $request->scopeLabel() }} @endif
                                    · {{ $request->created_at->diffForHumans() }}
                                </div>
                                @if ($request->decision_note)
                                    <div class="mya-answer">{{ $request->decision_note }}</div>
                                @endif
                            </div>
                            <x-filament::badge :color="$request->status->color()">{{ $request->status->label() }}</x-filament::badge>
                        </div>
                    @empty
                        <div class="mya-empty">{{ $t('no_requests') }}</div>
                    @endforelse
                    @if ($requests->isNotEmpty())
                        <div class="mya-foot"><a href="{{ $this->requestsUrl() }}">{{ $t('all_requests') }} →</a></div>
                    @endif
                </div>
            @endunless
        </div>
    </div>
</x-filament-panels::page>
