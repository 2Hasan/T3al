@props(['label' => null])

<span {{ $attributes->merge(['class' => 'inline-flex items-center gap-2.5']) }}>
    <x-brand-mark class="size-9" />
    <span class="flex flex-col items-start gap-1.5">
        <x-brand-word :class="filled($label) ? 'h-4.5' : 'h-5.75'" />
        @if (filled($label))
            <span class="text-xs leading-none font-medium text-muted">{{ $label }}</span>
        @endif
    </span>
</span>
