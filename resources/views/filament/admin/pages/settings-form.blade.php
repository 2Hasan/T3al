<x-filament-panels::page>
    <div class="grid items-start gap-5 lg:grid-cols-3">
        <form wire:submit="save" class="min-w-0 space-y-5 lg:col-span-2">
            {{ $this->form }}

            <x-filament::button type="submit" size="lg" class="w-full sm:w-auto" wire:target="save">
                {{ __('app.save') }}
            </x-filament::button>
        </form>

        <div class="min-w-0 lg:sticky lg:top-6">
            @include($aside)
        </div>
    </div>
</x-filament-panels::page>
