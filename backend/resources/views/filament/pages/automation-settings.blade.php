<x-filament-panels::page>
    <div class="max-w-xl">
        {{ $this->scopeSchema }}
    </div>

    <form wire:submit="save" class="grid gap-6">
        {{ $this->form }}

        <div class="flex flex-wrap items-center gap-3">
            <x-filament::button type="submit" icon="heroicon-m-check">
                {{ __('admin_automation.save') }}
            </x-filament::button>
            <x-filament::button
                color="gray"
                wire:click="resetToInherited"
                wire:confirm="{{ __('admin_automation.reset_confirm') }}"
                type="button"
            >
                {{ __('admin_automation.reset') }}
            </x-filament::button>
        </div>
    </form>
</x-filament-panels::page>
