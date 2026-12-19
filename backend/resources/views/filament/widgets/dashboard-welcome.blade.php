<x-filament-widgets::widget class="sufra-welcome">
    <div class="sufra-welcome__band">
        <div class="sufra-welcome__text">
            <p class="sufra-welcome__date">{{ $date }}</p>
            <h2 class="sufra-welcome__title">{{ $greeting }}</h2>
            @if ($scope)
                <p class="sufra-welcome__scope">{{ $scope }}</p>
            @endif
        </div>
        @if ($links !== [])
            <nav class="sufra-welcome__links" aria-label="{{ __('admin_dashboard.links.label') }}">
                @foreach ($links as $link)
                    <a href="{{ $link['url'] }}" class="sufra-welcome__link" wire:navigate>
                        <x-filament::icon :icon="$link['icon']" class="sufra-welcome__icon" />
                        <span>{{ $link['label'] }}</span>
                    </a>
                @endforeach
            </nav>
        @endif
    </div>
</x-filament-widgets::widget>
