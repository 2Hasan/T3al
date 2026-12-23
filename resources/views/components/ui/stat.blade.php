@props(['label', 'value', 'hint' => null, 'icon' => null, 'tone' => 'good', 'href' => null])

@php($tag = $href ? 'a' : 'div')

<{{ $tag }} @if ($href) href="{{ $href }}" @endif {{ $attributes->class([
    'card flex min-w-0 flex-col justify-between gap-3 p-4 sm:p-5',
    'transition-colors hover:border-line-strong' => $href,
]) }}>
    <span class="flex items-start justify-between gap-2">
        <span class="min-w-0 text-sm leading-snug break-words text-muted">{{ $label }}</span>
        @if ($icon)
            <span @class([
                'flex size-9 shrink-0 items-center justify-center rounded-xl max-[22rem]:hidden',
                'bg-tint text-tint-ink' => $tone === 'good',
                'bg-warn text-warn-ink' => $tone === 'warn',
                'bg-bad text-bad-ink' => $tone === 'bad',
                'bg-info text-info-ink' => $tone === 'info',
            ]) aria-hidden="true">
                @svg($icon, 'size-5')
            </span>
        @endif
    </span>
    <span class="min-w-0">
        <span class="block truncate text-2xl leading-tight font-bold text-ink tabular-nums sm:text-3xl">{{ $value }}</span>
        @if (filled($hint))
            <span class="mt-1 block text-xs leading-relaxed text-muted sm:text-sm">{{ $hint }}</span>
        @endif
    </span>
</{{ $tag }}>
