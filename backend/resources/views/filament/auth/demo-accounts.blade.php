{{--
    The demo accounts on the admin sign-in page (demo sites only):
    HQ and the brand manager as two buttons, then "Branch dashboards":
    a chip per brand and, under the chosen brand, a button per branch
    signing in as its manager. Every button calls Login::demoLogin(index).
    $company: list of accounts; $brands: brand name => list of accounts.
--}}
@php
    $roleIcons = ['hq_admin' => 'heroicon-m-building-office-2', 'brand_manager' => 'heroicon-m-sparkles', 'branch_manager' => 'heroicon-m-building-storefront'];
    $firstBrand = array_key_first($brands);
@endphp

<div class="sufra-demo" x-data="{ brand: @js($firstBrand) }">
    <div class="sufra-demo__head">
        <span class="sufra-demo__mark"><x-filament::icon icon="heroicon-m-bolt" /></span>
        <div>
            <p class="sufra-demo__title">{{ __('demo.title') }}</p>
            <p class="sufra-demo__hint">{{ __('demo.admin_hint') }}</p>
        </div>
    </div>

    @if ($company !== [])
        <div class="sufra-demo__roles">
            @foreach ($company as $account)
                <button
                    type="button"
                    class="sufra-demo__role"
                    wire:click="demoLogin({{ $account['index'] }})"
                    wire:loading.attr="disabled"
                    wire:target="demoLogin({{ $account['index'] }})"
                    title="{{ $account['name'] }}"
                >
                    <span class="sufra-demo__role-icon"><x-filament::icon :icon="$roleIcons[$account['role']] ?? 'heroicon-m-user'" /></span>
                    <span class="sufra-demo__role-text">
                        <span class="sufra-demo__role-label">{{ __('demo.roles.'.$account['role']) }}</span>
                        <span class="sufra-demo__role-name">{{ $account['name'] }}</span>
                    </span>
                    <x-filament::loading-indicator class="sufra-demo__spinner" wire:loading wire:target="demoLogin({{ $account['index'] }})" />
                </button>
            @endforeach
        </div>
    @endif

    @if ($brands !== [])
        <div class="sufra-demo__branches">
            <p class="sufra-demo__label">{{ __('demo.branches_title') }}</p>
            <div class="sufra-demo__brands" role="tablist" aria-label="{{ __('demo.pick_brand') }}">
                @foreach ($brands as $brand => $accounts)
                    <button
                        type="button"
                        role="tab"
                        class="sufra-demo__brand"
                        x-on:click="brand = @js($brand)"
                        x-bind:class="{ 'is-active': brand === @js($brand) }"
                        x-bind:aria-selected="brand === @js($brand) ? 'true' : 'false'"
                    >
                        {{ $brand }}
                        <span class="sufra-demo__brand-count">{{ count($accounts) }}</span>
                    </button>
                @endforeach
            </div>
            @foreach ($brands as $brand => $accounts)
                <div class="sufra-demo__grid" role="tabpanel" x-show="brand === @js($brand)" @if ($brand !== $firstBrand) x-cloak @endif>
                    @foreach ($accounts as $account)
                        <button
                            type="button"
                            class="sufra-demo__branch"
                            wire:click="demoLogin({{ $account['index'] }})"
                            wire:loading.attr="disabled"
                            wire:target="demoLogin({{ $account['index'] }})"
                            title="{{ __('demo.as_branch', ['branch' => $account['branch'], 'name' => $account['name']]) }}"
                        >
                            <span class="sufra-demo__branch-name">
                                <x-filament::icon icon="heroicon-m-building-storefront" class="sufra-demo__branch-icon" />
                                {{ $account['branch'] }}
                            </span>
                            <span class="sufra-demo__branch-manager">{{ $account['name'] }}</span>
                            <x-filament::loading-indicator class="sufra-demo__spinner" wire:loading wire:target="demoLogin({{ $account['index'] }})" />
                        </button>
                    @endforeach
                </div>
            @endforeach
        </div>
    @endif
</div>
