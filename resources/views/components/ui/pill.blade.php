@props(['tone' => 'neutral', 'icon' => null])

<span {{ $attributes->class([
    'inline-flex max-w-full shrink-0 items-center gap-1.5 rounded-full px-3 py-1 text-xs font-medium whitespace-nowrap',
    'bg-tint text-tint-ink' => $tone === 'good',
    'bg-warn text-warn-ink' => $tone === 'warn',
    'bg-bad text-bad-ink' => $tone === 'bad',
    'bg-info text-info-ink' => $tone === 'info',
    'border border-line bg-soft text-muted' => $tone === 'neutral',
]) }}>
    @if ($icon)
        @svg($icon, 'size-4 shrink-0', ['aria-hidden' => 'true'])
    @endif
    {{ $slot }}
</span>
