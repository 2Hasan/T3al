@props(['label' => null, 'markClass' => 'size-9'])

<span {{ $attributes->merge(['class' => 'inline-flex items-center gap-2.5']) }} dir="ltr">
    <x-brand-mark :class="$markClass" />
    <span class="flex flex-col leading-none">
        <span class="text-xl font-bold tracking-tight">T3al</span>
        @if (filled($label))
            <span class="mt-1 text-xs font-medium opacity-75">{{ $label }}</span>
        @endif
    </span>
</span>
