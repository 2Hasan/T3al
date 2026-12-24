@props(['value', 'label'])

{{-- A value to paste somewhere else, such as an identifier or an address. --}}
<div x-data="{ copied: false }" {{ $attributes->class('flex items-center gap-2 rounded-control border border-line bg-soft py-1.5 ps-4 pe-1.5') }}>
    <p class="min-w-0 flex-1 text-sm">
        <span class="block text-xs text-muted">{{ $label }}</span>
        <span class="ltr block font-medium break-all text-ink rtl:text-right">{{ $value }}</span>
    </p>
    <button type="button" class="btn btn-line min-h-11 shrink-0 px-3 text-sm" x-on:click="navigator.clipboard.writeText(@js($value)); copied = true; setTimeout(() => copied = false, 2000)">
        <span x-text="copied ? @js(__('app.copied')) : @js(__('app.copy'))" aria-live="polite">{{ __('app.copy') }}</span>
        <span class="sr-only">{{ $label }}</span>
    </button>
</div>
