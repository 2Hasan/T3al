<x-dynamic-component :component="$getFieldWrapperView()" :field="$field">
    <div class="flex flex-wrap gap-2">
        @foreach (\App\Support\StampIcon::options() as $key => $label)
            <label class="cursor-pointer" title="{{ $label }}">
                <input type="radio" name="{{ $getId() }}" value="{{ $key }}" class="peer sr-only" aria-label="{{ $label }}" {{ $applyStateBindingModifiers('wire:model') }}="{{ $getStatePath() }}">
                <span class="flex size-12 items-center justify-center rounded-xl border border-line-strong bg-surface text-muted transition-colors peer-checked:border-accent peer-checked:bg-tint peer-checked:text-tint-ink peer-focus-visible:outline-2 peer-focus-visible:outline-offset-2 peer-focus-visible:outline-mint-500">
                    <x-stamp-icon :name="$key" class="size-6" />
                </span>
            </label>
        @endforeach
    </div>
</x-dynamic-component>
