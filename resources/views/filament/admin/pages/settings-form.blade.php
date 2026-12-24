<x-filament-panels::page>
    <div class="grid items-start gap-5 wide:grid-cols-3">
        <form wire:submit="save" class="min-w-0 space-y-5 wide:col-span-2">
            {{ $this->form }}

            <x-filament::button type="submit" class="w-full sm:w-auto" wire:target="save">
                {{ __('app.save') }}
            </x-filament::button>
        </form>

        <div class="min-w-0 wide:sticky wide:top-6">
            @include($aside)
        </div>
    </div>
</x-filament-panels::page>
