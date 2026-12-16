<x-filament-panels::page>
    <div class="max-w-xl">
        {{ $this->scopeSchema }}
    </div>

    <form wire:submit="save" class="grid gap-6">
        {{ $this->form }}

        <div class="flex flex-wrap items-center gap-3">
            <x-filament::button type="submit" icon="heroicon-m-check">
                Save changes
            </x-filament::button>
            <x-filament::button
                color="gray"
                wire:click="resetToInherited"
                wire:confirm="Remove every override at this level and inherit from the level above?"
                type="button"
            >
                Reset to inherited
            </x-filament::button>
        </div>
    </form>
</x-filament-panels::page>
