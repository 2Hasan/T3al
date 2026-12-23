<div x-data="{ copied: false }" class="flex flex-col gap-3 sm:flex-row sm:items-center">
    <p class="ltr min-w-0 flex-1 truncate rounded-control border border-line bg-soft px-4 py-3 text-sm text-ink">{{ $url }}</p>
    <div class="flex flex-wrap gap-2 sm:flex-nowrap">
        <button type="button" class="btn btn-line grow px-3 text-sm sm:px-5" x-on:click="navigator.clipboard.writeText(@js($url)); copied = true; setTimeout(() => copied = false, 2000)">
            @svg('heroicon-o-clipboard-document', 'size-5', ['aria-hidden' => 'true'])
            <span x-text="copied ? @js(__('app.copied')) : @js(__('app.copy_link'))" aria-live="polite">{{ __('app.copy_link') }}</span>
        </button>
        @isset($openLabel)
            <a href="{{ $url }}" target="_blank" rel="noopener" class="btn btn-soft grow px-3 text-sm sm:px-5">
                @svg('heroicon-o-arrow-top-right-on-square', 'size-5', ['aria-hidden' => 'true'])
                {{ $openLabel }}
            </a>
        @endisset
    </div>
</div>
