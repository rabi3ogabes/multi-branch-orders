{{--
    Which phones ring for each branch (BranchPhonesPanel): one card per
    branch, those needing a phone first, and the QR code that sets one up.
--}}
@php
    $t = fn (string $key, array $replace = []): string => __('admin_dashboard.phones.'.$key, $replace);
@endphp
<x-filament-widgets::widget wire:poll.30s.visible>
    <x-filament::section
        :heading="$t('heading')"
        :description="$total === 0 ? null : ($attention === 0 ? $t('all_ready') : trans_choice('admin_dashboard.phones.attention', $attention, ['count' => $attention, 'total' => $total]))"
    >
        <x-slot name="afterHeader">
            <x-filament::modal id="branch-phone-setup" width="2xl">
                <x-slot name="trigger">
                    <x-filament::button color="gray" size="sm" icon="heroicon-m-qr-code">{{ $t('setup.button') }}</x-filament::button>
                </x-slot>
                <x-slot name="heading">{{ $t('setup.heading') }}</x-slot>
                <x-slot name="description">{{ $t('setup.description', ['version' => $minVersion]) }}</x-slot>

                <div class="sufra-setup">
                    <div class="sufra-setup__code">
                        <div class="sufra-setup__qr" role="img" aria-label="{{ $t('setup.scan') }}">{!! $qr !!}</div>
                        <span>{{ $t('setup.scan') }}</span>
                    </div>
                    <div class="sufra-setup__text">
                        <ol class="sufra-setup__steps">
                            @foreach (__('admin_dashboard.phones.setup.steps') as $step)
                                <li>{{ $step }}</li>
                            @endforeach
                        </ol>
                        <p class="sufra-setup__done">{{ $t('setup.done') }}</p>
                        <x-filament::link :href="$downloadUrl" icon="heroicon-m-arrow-down-tray" size="sm">{{ $t('setup.link') }}</x-filament::link>
                    </div>
                </div>
            </x-filament::modal>
        </x-slot>

        @if ($total === 0)
            <p class="sufra-board__empty">{{ $t('empty') }}</p>
        @else
            <ul class="sufra-phones">
                @foreach ($rows as $row)
                    <li class="sufra-phones__card is-{{ $row['state']->value }}" wire:key="branch-phones-{{ $row['id'] }}">
                        <div class="sufra-phones__head">
                            <a class="sufra-phones__branch" href="{{ $row['url'] }}" wire:navigate title="{{ __('branch_board.open_board') }}">
                                <span class="sufra-phones__name">{{ $row['name'] }}</span>
                                <span class="sufra-phones__brand">{{ $row['brand'] }}</span>
                            </a>
                            <span class="sufra-phones__state">{{ $t('state.'.$row['state']->value) }}</span>
                        </div>

                        @if ($row['phones'] !== [])
                            <ul class="sufra-phones__list">
                                @foreach ($row['phones'] as $phone)
                                    <li class="sufra-phones__phone">
                                        <x-filament::icon icon="heroicon-m-device-phone-mobile" class="sufra-phones__icon" />
                                        <span class="sufra-phones__who">{{ $phone->userName }}</span>
                                        <span @class(['sufra-phones__version', 'is-old' => $phone->outdated])>
                                            @if ($phone->version !== null)
                                                <bdi>{{ $phone->version }}</bdi>
                                            @else
                                                {{ $t('version_unknown') }}
                                            @endif
                                        </span>
                                        <span @class(['sufra-phones__seen', 'is-open' => $phone->open]) @if ($phone->seenAt) title="{{ $phone->seenAt->setTimezone($timezone)->format('Y-m-d H:i') }}" @endif>
                                            {{ $phone->open ? $t('open_now') : ($phone->seenAt ? $t('seen', ['time' => $phone->seenAt->diffForHumans()]) : $t('never_seen')) }}
                                        </span>
                                    </li>
                                @endforeach
                            </ul>
                            @if ($row['more'] > 0)
                                <p class="sufra-phones__more">{{ trans_choice('admin_dashboard.phones.more', $row['more'], ['count' => $row['more']]) }}</p>
                            @endif
                        @endif

                        @if ($row['state']->needsAttention())
                            <p class="sufra-phones__help">{{ $t('help.'.$row['state']->value, ['version' => $minVersion]) }}</p>
                        @endif
                    </li>
                @endforeach
            </ul>

            @if ($hidden > 0)
                <div class="sufra-phones__all">
                    <x-filament::button color="gray" size="sm" wire:click="$set('showAll', true)">{{ $t('show_all', ['count' => $total]) }}</x-filament::button>
                </div>
            @endif
        @endif
    </x-filament::section>
</x-filament-widgets::widget>
