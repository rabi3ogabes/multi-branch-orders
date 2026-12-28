{{--
    A branch's own dashboard (BranchOrdersBoard):

    1. The maroon command band: the brand, the branch (a picker when the
       viewer looks after several), its open or closed state, a live mark,
       the branch's clock, and today's numbers.
    2. The toolbar: one chip per status group with its count (the board,
       each group, late orders), and the order type.
    3. The board: one column per live group, longest-waiting first and late
       orders on top; under it, what was delivered and cancelled today. One
       group chosen: that group's orders in a grid.
    4. The sheet: a press on an order slides its details in from the side,
       with the kitchen's buttons on top (accept with a prep time, reject,
       one step on, cancel with a reason). See OrderMoves.

    Re-reads every 10 seconds (wire:poll). Styles: public/css/sufra/admin.css
    ("branch board").
--}}
@php
    use App\Domain\Orders\Board\BranchBoard;

    $t = fn (string $key, array $replace = []): string => __('branch_board.'.$key, $replace);
    $typeIcons = ['delivery' => 'heroicon-m-map-pin', 'pickup' => 'heroicon-m-shopping-bag', 'drive_thru' => 'heroicon-m-truck'];
    $groupIcons = ['new' => 'heroicon-m-bell-alert', 'accepted' => 'heroicon-m-hand-thumb-up', 'preparing' => 'heroicon-m-fire', 'ready' => 'heroicon-m-check-badge', 'out' => 'heroicon-m-paper-airplane', 'delivered' => 'heroicon-m-check-circle', 'cancelled' => 'heroicon-m-x-circle'];
    $branchCount = array_sum(array_map('count', $branches));
    $filter = $this->filter;
    $cards = $board === null ? [] : match (true) {
        $filter === 'late' => $board->lateCards(),
        $filter !== 'board' => $board->groups[$filter] ?? [],
        default => [],
    };
    $doneShown = 6;
@endphp

<x-filament-widgets::widget>
    <div class="sbb" wire:poll.10s>
        @if ($branch === null || $board === null)
            <div class="sbb-empty-page">
                <x-filament::icon icon="heroicon-o-building-storefront" class="sbb-empty-page__icon" />
                <h2>{{ $t('no_branch.title') }}</h2>
                <p>{{ $t('no_branch.body') }}</p>
            </div>
        @else
            {{-- 1. Command band --}}
            <section class="sbb-command" aria-label="{{ $branch->localized('name') }}">
                <div class="sbb-top">
                    <div class="sbb-id">
                        <span class="sbb-brand">{{ $branch->brand->localized('name') }}</span>
                        <div class="sbb-name-row">
                            @if ($branchCount > 1)
                                <label class="sbb-sr" for="sbb-branch">{{ $t('pick_branch') }}</label>
                                <select id="sbb-branch" class="sbb-select" wire:model.live="branchId">
                                    @foreach ($branches as $brandName => $options)
                                        <optgroup label="{{ $brandName }}">
                                            @foreach ($options as $id => $name)
                                                <option value="{{ $id }}">{{ $name }}</option>
                                            @endforeach
                                        </optgroup>
                                    @endforeach
                                </select>
                            @else
                                <h2 class="sbb-name">{{ $branch->localized('name') }}</h2>
                            @endif
                            <span class="sbb-state sbb-state--{{ $board->state['key'] }}">
                                <i aria-hidden="true"></i>{{ $board->state['label'] }}
                            </span>
                            @if ($board->state['note'])
                                <span class="sbb-state-note">{{ $board->state['note'] }}</span>
                            @endif
                        </div>
                    </div>
                    <div class="sbb-aside">
                        <span class="sbb-live" title="{{ $t('live_hint') }}"><i aria-hidden="true"></i>{{ $t('live') }}</span>
                        <div class="sbb-clock">
                            <span class="sbb-clock-time">{{ $clock?->format('H:i') }}</span>
                            <span class="sbb-clock-date">{{ $clock?->translatedFormat('l j F') }}</span>
                        </div>
                    </div>
                </div>

                <div class="sbb-kpis">
                    <div class="sbb-kpi">
                        <span class="sbb-kpi-label">{{ $t('kpi.orders') }}</span>
                        <span class="sbb-kpi-value">{{ number_format($board->ordersToday) }}</span>
                        <span class="sbb-kpi-note">{{ $t('kpi.orders_note') }}</span>
                    </div>
                    <div class="sbb-kpi">
                        <span class="sbb-kpi-label">{{ $t('kpi.revenue') }}</span>
                        <span class="sbb-kpi-value sbb-kpi-value--money">{{ $board->revenue }}</span>
                        <span class="sbb-kpi-note">{{ $t('kpi.revenue_note') }}</span>
                    </div>
                    <div @class(['sbb-kpi', 'sbb-kpi--gold' => $board->waiting > 0])>
                        <span class="sbb-kpi-label">{{ $t('kpi.live') }}</span>
                        <span class="sbb-kpi-value">{{ number_format($board->live) }}</span>
                        <span class="sbb-kpi-note">{{ trans_choice('branch_board.kpi.waiting', $board->waiting, ['count' => $board->waiting]) }}</span>
                    </div>
                    <button type="button" wire:click="setFilter('late')" @class(['sbb-kpi sbb-kpi--button', 'sbb-kpi--late' => $board->late > 0])>
                        <span class="sbb-kpi-label">{{ $t('kpi.late') }}</span>
                        <span class="sbb-kpi-value">{{ number_format($board->late) }}</span>
                        <span class="sbb-kpi-note">{{ $board->late > 0 ? $t('kpi.late_note') : $t('kpi.late_none') }}</span>
                    </button>
                    <div class="sbb-kpi">
                        <span class="sbb-kpi-label">{{ $t('kpi.accept') }}</span>
                        <span class="sbb-kpi-value">{{ $board->avgAcceptSeconds === null ? '—' : BranchBoard::elapsed($board->avgAcceptSeconds) }}</span>
                        <span class="sbb-kpi-note">{{ $t('kpi.accept_note') }}</span>
                    </div>
                    <div class="sbb-kpi">
                        <span class="sbb-kpi-label">{{ $t('kpi.done') }}</span>
                        <span class="sbb-kpi-value">{{ number_format($board->delivered) }}</span>
                        <span class="sbb-kpi-note">{{ trans_choice('branch_board.kpi.cancelled', $board->cancelled, ['count' => $board->cancelled]) }}</span>
                    </div>
                </div>
            </section>

            {{-- 2. Toolbar --}}
            <div class="sbb-toolbar">
                <div class="sbb-chips" role="tablist" aria-label="{{ $t('filter_label') }}">
                    <button type="button" role="tab" aria-selected="{{ $filter === 'board' ? 'true' : 'false' }}" wire:click="setFilter('board')" @class(['sbb-chip sbb-chip--board', 'is-active' => $filter === 'board'])>
                        <x-filament::icon icon="heroicon-m-squares-2x2" class="sbb-chip-icon" />
                        {{ $t('filters.board') }}
                        <span class="sbb-chip-count">{{ $board->live }}</span>
                    </button>
                    @foreach (array_keys(BranchBoard::GROUPS) as $group)
                        <button type="button" role="tab" aria-selected="{{ $filter === $group ? 'true' : 'false' }}" wire:click="setFilter('{{ $group }}')" @class(['sbb-chip', 'sbb-chip--'.$group, 'is-active' => $filter === $group])>
                            <i class="sbb-dot sbb-dot--{{ $group }}" aria-hidden="true"></i>
                            {{ $t('groups.'.$group) }}
                            <span class="sbb-chip-count">{{ $board->count($group) }}</span>
                        </button>
                    @endforeach
                    <button type="button" role="tab" aria-selected="{{ $filter === 'late' ? 'true' : 'false' }}" wire:click="setFilter('late')" @class(['sbb-chip sbb-chip--late', 'is-active' => $filter === 'late', 'has-late' => $board->late > 0])>
                        <x-filament::icon icon="heroicon-m-exclamation-triangle" class="sbb-chip-icon" />
                        {{ $t('filters.late') }}
                        <span class="sbb-chip-count">{{ $board->late }}</span>
                    </button>
                </div>
                <div class="sbb-types" role="group" aria-label="{{ $t('type_label') }}">
                    @foreach (['all', ...BranchBoard::TYPES] as $type)
                        <button type="button" wire:click="setType('{{ $type }}')" aria-pressed="{{ $this->type === $type ? 'true' : 'false' }}" @class(['sbb-type', 'is-active' => $this->type === $type])>
                            @if ($type !== 'all')
                                <x-filament::icon :icon="$typeIcons[$type]" class="sbb-type-icon" />
                            @endif
                            {{ $t('types.'.$type) }}
                        </button>
                    @endforeach
                </div>
            </div>

            {{-- 3. Board --}}
            @if ($filter === 'board')
                <div class="sbb-board">
                    @foreach (BranchBoard::LIVE as $group)
                        <section class="sbb-col sbb-col--{{ $group }}" aria-labelledby="sbb-col-{{ $group }}">
                            <header class="sbb-col-head">
                                <span class="sbb-col-icon"><x-filament::icon :icon="$groupIcons[$group]" /></span>
                                <div class="sbb-col-title">
                                    <h3 id="sbb-col-{{ $group }}">{{ $t('groups.'.$group) }}</h3>
                                    <p>{{ $t('group_hints.'.$group) }}</p>
                                </div>
                                <span class="sbb-col-count">{{ $board->count($group) }}</span>
                            </header>
                            <div class="sbb-col-body">
                                @forelse ($board->groups[$group] as $card)
                                    @include('filament.widgets.partials.branch-order-card', ['card' => $card, 'typeIcons' => $typeIcons])
                                @empty
                                    <p class="sbb-col-empty">{{ $t('empty_group') }}</p>
                                @endforelse
                            </div>
                        </section>
                    @endforeach
                </div>

                <section class="sbb-done" aria-labelledby="sbb-done-title">
                    <header class="sbb-section-head">
                        <h3 id="sbb-done-title">{{ $t('done_title') }}</h3>
                        <p>{{ $t('done_hint') }}</p>
                    </header>
                    <div class="sbb-done-grid">
                        @foreach (BranchBoard::DONE as $group)
                            <div class="sbb-done-col sbb-done-col--{{ $group }}">
                                <div class="sbb-done-head">
                                    <i class="sbb-dot sbb-dot--{{ $group }}" aria-hidden="true"></i>
                                    <span>{{ $t('groups.'.$group) }}</span>
                                    <span class="sbb-col-count">{{ $board->count($group) }}</span>
                                </div>
                                @forelse (array_slice($board->groups[$group], 0, $doneShown) as $card)
                                    <button type="button" class="sbb-row" wire:click="openOrder({{ $card['id'] }})">
                                        <span class="sbb-code">{{ $card['code'] }}</span>
                                        <span class="sbb-row-type"><x-filament::icon :icon="$typeIcons[$card['type']]" class="sbb-row-icon" />{{ $card['type_label'] }}</span>
                                        <span class="sbb-row-status">{{ $card['status_label'] }}</span>
                                        <span class="sbb-row-time">{{ $card['placed'] }}</span>
                                        <span class="sbb-row-total">{{ $card['total'] }}</span>
                                    </button>
                                @empty
                                    <p class="sbb-col-empty">{{ $t('empty_done.'.$group) }}</p>
                                @endforelse
                                @if ($board->count($group) > $doneShown)
                                    <button type="button" class="sbb-more" wire:click="setFilter('{{ $group }}')">
                                        {{ $t('see_all', ['count' => $board->count($group)]) }}
                                        <x-filament::icon icon="heroicon-m-arrow-long-right" class="sbb-more-icon" />
                                    </button>
                                @endif
                            </div>
                        @endforeach
                    </div>
                </section>
            @else
                <section class="sbb-focus sbb-focus--{{ $filter }}" aria-labelledby="sbb-focus-title">
                    <header class="sbb-section-head">
                        <h3 id="sbb-focus-title">
                            @if ($filter === 'late')
                                {{ $t('filters.late') }}
                            @else
                                {{ $t('groups.'.$filter) }}
                            @endif
                            <span class="sbb-col-count">{{ count($cards) }}</span>
                        </h3>
                        <p>{{ $filter === 'late' ? $t('late_hint') : $t('group_hints.'.$filter) }}</p>
                    </header>
                    @if ($cards === [])
                        <div class="sbb-focus-empty">
                            <x-filament::icon icon="heroicon-o-sparkles" class="sbb-focus-empty__icon" />
                            <p>{{ $filter === 'late' ? $t('empty_late') : $t('empty_group') }}</p>
                        </div>
                    @else
                        <div class="sbb-grid">
                            @foreach ($cards as $card)
                                @include('filament.widgets.partials.branch-order-card', ['card' => $card, 'typeIcons' => $typeIcons])
                            @endforeach
                        </div>
                    @endif
                </section>
            @endif
        @endif
    </div>

    {{-- 4. The order sheet --}}
    <x-filament::modal id="branch-board-order" slide-over width="lg">
        @if ($sheet !== null)
            <div class="sbb-sheet">
                <header class="sbb-sheet-head">
                    <div>
                        <span class="sbb-sheet-kicker">{{ $t('sheet.order') }}</span>
                        <h2 class="sbb-sheet-code">{{ $sheet['code'] }}</h2>
                    </div>
                    <span class="sbb-badge sbb-badge--{{ $sheet['group'] }}">{{ $sheet['status_label'] }}</span>
                </header>
                <div class="sbb-sheet-facts">
                    <span><x-filament::icon :icon="$typeIcons[$sheet['type']]" class="sbb-fact-icon" />{{ $sheet['type_label'] }}</span>
                    <span><x-filament::icon icon="heroicon-m-clock" class="sbb-fact-icon" />{{ $t('sheet.placed', ['time' => $sheet['placed']]) }}</span>
                    @if ($sheet['promised'])
                        <span><x-filament::icon icon="heroicon-m-flag" class="sbb-fact-icon" />{{ $t('sheet.promised', ['time' => $sheet['promised']]) }}</span>
                    @endif
                    @if ($sheet['type'] === 'drive_thru' && $sheet['pickup_at'])
                        <span><x-filament::icon icon="heroicon-m-calendar" class="sbb-fact-icon" />{{ $t('sheet.pickup_at', ['time' => $sheet['pickup_at']]) }}</span>
                    @endif
                    <span><x-filament::icon icon="heroicon-m-device-phone-mobile" class="sbb-fact-icon" />{{ $sheet['channel'] }}</span>
                </div>

                @php($moves = $sheet['actions'])
                @if ($moves['accept'] || $moves['reject'] || $moves['next'] || $moves['cancel'] || $moves['waiting'] || (! $moves['can'] && in_array($sheet['group'], BranchBoard::LIVE, true)))
                    <section
                        class="sbb-moves"
                        wire:key="moves-{{ $sheet['id'] }}-{{ $sheet['status'] }}"
                        x-data="{ mode: 'main', prep: {{ $moves['accept']['default'] ?? 15 }}, reason: null }"
                        aria-label="{{ $t('actions.title') }}"
                    >
                        <span class="sbb-moves-kicker">{{ $t('actions.title') }}</span>

                        @if (! $moves['can'])
                            <p class="sbb-moves-note">{{ $t('actions.view_only') }}</p>
                        @endif

                        {{-- Main: the one obvious next press. --}}
                        <div x-show="mode === 'main'" class="sbb-moves-main">
                            @if ($moves['accept'])
                                <p class="sbb-moves-title">{{ $t('actions.prep_title') }}</p>
                                <div class="sbb-moves-chips" role="radiogroup" aria-label="{{ $t('actions.prep_title') }}">
                                    @foreach ($moves['accept']['choices'] as $minutes)
                                        <button
                                            type="button"
                                            role="radio"
                                            class="sbb-move-chip"
                                            x-on:click="prep = {{ $minutes }}"
                                            x-bind:aria-checked="prep === {{ $minutes }} ? 'true' : 'false'"
                                        >{{ $t('actions.minutes', ['minutes' => $minutes]) }}</button>
                                    @endforeach
                                </div>
                                <p class="sbb-moves-hint">{{ $t('actions.prep_hint') }}</p>
                                <div class="sbb-moves-row">
                                    <button
                                        type="button"
                                        class="sbb-move sbb-move--primary"
                                        x-on:click="$wire.moveOrder('accepted', null, prep)"
                                        wire:loading.attr="disabled"
                                        wire:target="moveOrder"
                                    >
                                        <x-filament::icon icon="heroicon-m-check" class="sbb-move-icon" />
                                        <span wire:loading.remove wire:target="moveOrder" x-text="@js($t('actions.accept_with', ['minutes' => '__M__'])).replace('__M__', prep)">{{ $t('actions.accept_with', ['minutes' => $moves['accept']['default']]) }}</span>
                                        <span wire:loading wire:target="moveOrder">{{ $t('actions.working') }}</span>
                                    </button>
                                    @if ($moves['reject'])
                                        <button type="button" class="sbb-move sbb-move--quiet-danger" x-on:click="mode = 'reject'; reason = null">
                                            <x-filament::icon icon="heroicon-m-x-mark" class="sbb-move-icon" />
                                            {{ $t('actions.reject') }}
                                        </button>
                                    @endif
                                </div>
                            @endif

                            @if ($moves['next'])
                                <button
                                    type="button"
                                    class="sbb-move sbb-move--primary sbb-move--wide sbb-move--{{ $moves['next']['to'] }}"
                                    wire:click="moveOrder('{{ $moves['next']['to'] }}')"
                                    wire:loading.attr="disabled"
                                    wire:target="moveOrder"
                                >
                                    <x-filament::icon :icon="$moves['next']['icon']" class="sbb-move-icon" />
                                    <span wire:loading.remove wire:target="moveOrder">{{ $moves['next']['label'] }}</span>
                                    <span wire:loading wire:target="moveOrder">{{ $t('actions.working') }}</span>
                                </button>
                            @endif

                            @if ($moves['waiting'])
                                <p class="sbb-moves-note">
                                    <x-filament::icon icon="heroicon-m-truck" class="sbb-move-icon" />
                                    {{ $moves['waiting'] }}
                                </p>
                            @endif

                            @if ($moves['cancel'])
                                <button type="button" class="sbb-move-link" x-on:click="mode = 'cancel'; reason = null">
                                    {{ $t('actions.cancel') }}
                                </button>
                            @endif
                        </div>

                        {{-- Reject or cancel: a reason first, then a deliberate press. --}}
                        @foreach (['reject' => 'rejected', 'cancel' => 'cancelled_by_branch'] as $mode => $to)
                            @if ($moves[$mode])
                                <div x-show="mode === '{{ $mode }}'" x-cloak class="sbb-moves-main">
                                    <p class="sbb-moves-title">{{ $t('actions.'.$mode.'_title') }}</p>
                                    <div class="sbb-moves-chips" role="radiogroup" aria-label="{{ $t('actions.'.$mode.'_title') }}">
                                        @foreach ($moves[$mode] as $reason)
                                            <button
                                                type="button"
                                                role="radio"
                                                class="sbb-move-chip sbb-move-chip--reason"
                                                x-on:click="reason = '{{ $reason }}'"
                                                x-bind:aria-checked="reason === '{{ $reason }}' ? 'true' : 'false'"
                                            >{{ $t('actions.reasons.'.$reason) }}</button>
                                        @endforeach
                                    </div>
                                    @if ($mode === 'cancel')
                                        <p class="sbb-moves-hint">{{ $t('actions.cancel_hint') }}</p>
                                    @endif
                                    <div class="sbb-moves-row">
                                        <button
                                            type="button"
                                            class="sbb-move sbb-move--danger"
                                            x-bind:disabled="reason === null"
                                            x-on:click="$wire.moveOrder('{{ $to }}', reason)"
                                            wire:loading.attr="disabled"
                                            wire:target="moveOrder"
                                        >
                                            <span wire:loading.remove wire:target="moveOrder">{{ $t('actions.'.$mode.'_confirm') }}</span>
                                            <span wire:loading wire:target="moveOrder">{{ $t('actions.working') }}</span>
                                        </button>
                                        <button type="button" class="sbb-move sbb-move--ghost" x-on:click="mode = 'main'">{{ $t('actions.back') }}</button>
                                    </div>
                                </div>
                            @endif
                        @endforeach
                    </section>
                @endif

                @include('filament.widgets.partials.branch-order-status', ['manual' => $sheet['manual'], 'offered' => $moves])

                <section class="sbb-sheet-block">
                    <h3>{{ $t('sheet.customer') }}</h3>
                    <p class="sbb-sheet-strong">{{ $sheet['customer'] ?? '—' }}</p>
                    @if ($sheet['phone'])
                        <a class="sbb-sheet-link" href="tel:{{ $sheet['phone'] }}" dir="ltr">{{ $sheet['phone'] }}</a>
                    @endif
                    @foreach ($sheet['address'] as $line)
                        <p class="sbb-sheet-muted">{{ $line }}</p>
                    @endforeach
                    @if ($sheet['vehicle'])
                        <p class="sbb-sheet-muted">{{ $t('sheet.car', ['car' => $sheet['vehicle']]) }}</p>
                    @endif
                    @if ($sheet['driver'])
                        <p class="sbb-sheet-muted">{{ $t('sheet.driver', ['name' => $sheet['driver']]) }}</p>
                    @endif
                    @if ($sheet['notes'])
                        <p class="sbb-sheet-note">{{ $sheet['notes'] }}</p>
                    @endif
                </section>

                <section class="sbb-sheet-block">
                    <h3>{{ $t('sheet.items') }}</h3>
                    <ul class="sbb-items">
                        @foreach ($sheet['items'] as $item)
                            <li>
                                <span class="sbb-qty">{{ $item['quantity'] }}×</span>
                                <div class="sbb-item-main">
                                    <span class="sbb-item-name">{{ $item['name'] }}</span>
                                    @if ($item['options'] !== '')
                                        <span class="sbb-item-options">{{ $item['options'] }}</span>
                                    @endif
                                    @if ($item['notes'])
                                        <span class="sbb-item-notes">“{{ $item['notes'] }}”</span>
                                    @endif
                                </div>
                                <span class="sbb-item-total">{{ $item['total'] }}</span>
                            </li>
                        @endforeach
                    </ul>
                    <dl class="sbb-totals">
                        <div><dt>{{ $t('sheet.subtotal') }}</dt><dd>{{ $sheet['subtotal'] }}</dd></div>
                        @if ($sheet['delivery_fee'])
                            <div><dt>{{ $t('sheet.delivery_fee') }}</dt><dd>{{ $sheet['delivery_fee'] }}</dd></div>
                        @endif
                        @if ($sheet['discount'])
                            <div><dt>{{ $t('sheet.discount') }}</dt><dd>{{ $sheet['discount'] }}</dd></div>
                        @endif
                        <div class="sbb-total-row"><dt>{{ $t('sheet.total') }}</dt><dd>{{ $sheet['total'] }}</dd></div>
                    </dl>
                    <p class="sbb-sheet-muted">{{ $sheet['payment'] }}</p>
                </section>

                <section class="sbb-sheet-block">
                    <h3>{{ $t('sheet.timeline') }}</h3>
                    @if ($sheet['timeline'] === [])
                        <p class="sbb-sheet-muted">{{ $t('sheet.no_timeline') }}</p>
                    @else
                        <ol class="sbb-timeline">
                            @foreach ($sheet['timeline'] as $step)
                                <li @class(['is-last' => $loop->last])>
                                    <span class="sbb-timeline-time">{{ $step['time'] }}</span>
                                    <span class="sbb-timeline-label">{{ $step['label'] }}</span>
                                    <span class="sbb-timeline-by">{{ $step['by'] }}</span>
                                </li>
                            @endforeach
                        </ol>
                    @endif
                </section>
            </div>
        @else
            <p class="sbb-sheet-muted">{{ $t('sheet.loading') }}</p>
        @endif
    </x-filament::modal>
</x-filament-widgets::widget>
