@props(['icon' => 'heroicon-o-inbox', 'title', 'text' => null])

<div {{ $attributes->merge(['class' => 'flex flex-col items-center px-4 py-10 text-center']) }}>
    <span class="flex size-14 items-center justify-center rounded-2xl bg-tint text-tint-ink" aria-hidden="true">
        @svg($icon, 'size-7')
    </span>
    <p class="mt-4 font-semibold text-ink">{{ $title }}</p>
    @if (filled($text))
        <p class="mt-1 max-w-sm text-sm leading-relaxed text-muted">{{ $text }}</p>
    @endif
    @if ($slot->isNotEmpty())
        <div class="mt-5">{{ $slot }}</div>
    @endif
</div>
