@props(['now', 'before', 'period'])

{{-- Compares a figure with the period before it. Nothing to compare with means no percentage. --}}
@php
    $difference = $before > 0 ? (int) round(($now - $before) / $before * 100) : null;
@endphp

<span {{ $attributes->merge(['class' => 'inline-flex items-center gap-1 text-sm']) }}>
    @if ($difference === null)
        <span class="text-muted">{{ __('app.no_comparison') }}</span>
    @elseif ($difference === 0)
        <span class="text-muted">{{ __('app.same_as_before', ['period' => $period]) }}</span>
    @else
        @svg($difference > 0 ? 'heroicon-m-arrow-up' : 'heroicon-m-arrow-down', 'size-4 shrink-0 '.($difference > 0 ? 'text-link' : 'text-bad-ink'), ['aria-hidden' => 'true'])
        <span class="text-muted"><b @class(['font-semibold', 'text-link' => $difference > 0, 'text-bad-ink' => $difference < 0])>{{ abs($difference) }}%</b> {{ __($difference > 0 ? 'app.more_than' : 'app.less_than', ['period' => $period]) }}</span>
    @endif
</span>
