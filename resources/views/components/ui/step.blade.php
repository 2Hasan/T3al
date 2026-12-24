@props(['number', 'title', 'text' => null, 'done' => false, 'current' => false])

{{-- One step of a numbered list. The next one to do stands out. --}}
<li {{ $attributes->class('flex items-start gap-3') }}>
    <span @class([
        'flex size-8 shrink-0 items-center justify-center rounded-full text-sm font-semibold',
        'bg-tint text-tint-ink' => $done,
        'bg-accent text-accent-ink' => ! $done && $current,
        'border-2 border-line-strong text-muted' => ! $done && ! $current,
    ]) aria-hidden="true">
        @if ($done)
            @svg('heroicon-m-check', 'size-4')
        @else
            {{ $number }}
        @endif
    </span>
    <div class="min-w-0 flex-1 pt-0.5">
        <p class="font-medium text-ink">
            {{ $title }}
            @if ($done)
                <span class="sr-only">({{ __('app.done') }})</span>
            @endif
        </p>
        @if (filled($text))
            <p class="mt-0.5 text-sm leading-relaxed text-muted">{{ $text }}</p>
        @endif
        @if ($slot->hasActualContent())
            <div class="mt-3 space-y-3">{{ $slot }}</div>
        @endif
    </div>
</li>
