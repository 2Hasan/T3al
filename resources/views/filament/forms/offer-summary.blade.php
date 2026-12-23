@if (filled($summary))
    <div class="flex items-start gap-3 rounded-control bg-tint p-4 text-tint-ink" role="status">
        @svg('heroicon-o-sparkles', 'mt-0.5 size-5 shrink-0', ['aria-hidden' => 'true'])
        <div class="min-w-0">
            <p class="text-xs">{{ __('app.offer_will_do') }}</p>
            <p class="mt-0.5 leading-relaxed font-medium">{{ $summary }}</p>
        </div>
    </div>
@endif
