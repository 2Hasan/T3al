<x-dynamic-component :component="$getFieldWrapperView()" :field="$field">
    <div class="grid grid-cols-4 gap-2 sm:gap-3">
        @foreach (\App\Support\CardPalette::all() as $key => $colours)
            <label class="group cursor-pointer">
                <input type="radio" name="{{ $getId() }}" value="{{ $key }}" class="peer sr-only" {{ $applyStateBindingModifiers('wire:model') }}="{{ $getStatePath() }}">
                <span class="flex aspect-[1.6] items-center justify-center gap-1 rounded-xl min-[24rem]:gap-1.5 md:max-xl:gap-1 outline-2 outline-offset-3 outline-transparent transition-[outline-color] peer-checked:outline-accent peer-focus-visible:outline-mint-500"
                      style="background-color: {{ $colours['background'] }};" aria-hidden="true">
                    <span class="size-3 rounded-full min-[24rem]:size-3.5 sm:size-4 md:max-xl:size-3" style="background-color: {{ $colours['foreground'] }};"></span>
                    <span class="size-3 rounded-full min-[24rem]:size-3.5 sm:size-4 md:max-xl:size-3" style="background-color: {{ $colours['foreground'] }};"></span>
                    <span class="size-3 rounded-full border-2 border-dashed min-[24rem]:size-3.5 sm:size-4 md:max-xl:size-3" style="border-color: {{ $colours['label'] }};"></span>
                </span>
                <span class="mt-2 block text-center text-xs text-muted peer-checked:font-semibold peer-checked:text-ink">{{ __('app.palette_'.$key) }}</span>
            </label>
        @endforeach
    </div>
</x-dynamic-component>
