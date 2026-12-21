{{-- One order on the branch board. $card: BranchBoard::card(); $typeIcons: type => icon. --}}
<button
    type="button"
    wire:key="sbb-card-{{ $card['id'] }}"
    wire:click="openOrder({{ $card['id'] }})"
    @class(['sbb-card', 'sbb-card--'.$card['group'], 'sbb-card--late' => $card['late'], 'sbb-card--held' => $card['held']])
    aria-label="{{ __('branch_board.card_label', ['code' => $card['code'], 'status' => $card['status_label']]) }}"
>
    <span class="sbb-card-top">
        <span class="sbb-code">{{ $card['code'] }}</span>
        <span class="sbb-badge sbb-badge--{{ $card['group'] }}">{{ $card['status_label'] }}</span>
    </span>
    <span class="sbb-card-meta">
        <span class="sbb-card-type"><x-filament::icon :icon="$typeIcons[$card['type']]" class="sbb-card-icon" />{{ $card['type_label'] }}</span>
        <span class="sbb-card-dot" aria-hidden="true">·</span>
        <span>{{ __('branch_board.placed_at', ['time' => $card['placed']]) }}</span>
        @if ($card['cash'])
            <span class="sbb-tag">{{ __('branch_board.cash') }}</span>
        @endif
    </span>
    <span class="sbb-card-foot">
        <span class="sbb-card-figures">
            <span>{{ trans_choice('branch_board.items', $card['items'], ['count' => $card['items']]) }}</span>
            <strong>{{ $card['total'] }}</strong>
        </span>
        @if ($card['held'])
            <span class="sbb-timer sbb-timer--held" title="{{ __('branch_board.held_hint') }}">
                <x-filament::icon icon="heroicon-m-pause-circle" class="sbb-timer-icon" />
                {{ $card['pickup_at'] ? __('branch_board.held_until', ['time' => $card['pickup_at']]) : __('branch_board.held') }}
            </span>
        @else
            <span @class(['sbb-timer', 'sbb-timer--late' => $card['late']]) title="{{ __('branch_board.since_hint') }}">
                <x-filament::icon :icon="$card['late'] ? 'heroicon-m-exclamation-triangle' : 'heroicon-m-clock'" class="sbb-timer-icon" />
                @if ($card['late'])
                    {{ __('branch_board.late_for', ['time' => $card['since']]) }}
                @else
                    {{ $card['since'] }}
                @endif
            </span>
        @endif
    </span>
</button>
