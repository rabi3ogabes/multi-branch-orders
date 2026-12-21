<x-filament-widgets::widget>
    <x-filament::section :heading="__('admin_dashboard.board.heading')" :description="__('admin_dashboard.board.description')">
        @if ($rows === [])
            <p class="sufra-board__empty">{{ __('admin_dashboard.board.empty') }}</p>
        @else
            <ol class="sufra-board">
                @foreach ($rows as $i => $row)
                    <li class="sufra-board__row">
                        <span class="sufra-board__rank">{{ $i + 1 }}</span>
                        <div class="sufra-board__main">
                            <div class="sufra-board__line">
                                <a class="sufra-board__name" href="{{ $row['url'] }}" wire:navigate title="{{ __('branch_board.open_board') }}">
                                    <span @class(['sufra-board__dot', 'is-'.$row['status'] => $row['status']]) title="{{ $row['status'] ? __('admin_dashboard.board.status.'.$row['status']) : '' }}"></span>
                                    {{ $row['name'] }}
                                </a>
                                <span class="sufra-board__revenue">{{ $row['revenue'] }}</span>
                            </div>
                            <div class="sufra-board__bar"><span style="width: {{ $row['share'] }}%"></span></div>
                            <div class="sufra-board__meta">
                                {{ trans_choice('admin_dashboard.board.orders', $row['orders'], ['count' => $row['orders']]) }}
                                · {{ __('admin_dashboard.board.live', ['count' => $row['live']]) }}
                                @if ($row['late'] > 0)
                                    · <span class="sufra-board__late">{{ __('admin_dashboard.board.late', ['count' => $row['late']]) }}</span>
                                @endif
                            </div>
                        </div>
                    </li>
                @endforeach
            </ol>
        @endif
    </x-filament::section>
</x-filament-widgets::widget>
