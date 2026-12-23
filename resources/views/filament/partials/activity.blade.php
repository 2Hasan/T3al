{{-- What happened in one operation: an icon, the operation, and whether it was undone. --}}
@php
    $isStamp = $activity->type === \App\Enums\CardActivityType::Stamp;
    $undone = $activity->isReversed();
@endphp

<div class="flex min-w-0 items-center gap-3">
    <span @class([
        'flex size-9 shrink-0 items-center justify-center rounded-xl',
        'bg-soft text-muted' => $undone,
        'bg-tint text-tint-ink' => ! $undone && $isStamp,
        'bg-warn text-warn-ink' => ! $undone && ! $isStamp,
    ]) aria-hidden="true">
        @svg($undone ? 'heroicon-o-arrow-uturn-left' : ($isStamp ? 'heroicon-o-check-badge' : 'heroicon-o-gift'), 'size-5')
    </span>
    <span class="min-w-0">
        <span @class(['block text-sm font-medium', 'text-ink' => ! $undone, 'text-muted line-through' => $undone])>{{ $activity->summary() }}</span>
        @if ($undone)
            <span class="block text-xs text-muted">{{ __('app.undone') }}</span>
        @elseif ($activity->bonus > 0)
            <span class="block text-xs text-muted">{{ __('app.includes_bonus', ['stamps' => trans_choice('app.stamps_count', $activity->bonus, ['count' => $activity->bonus])]) }}</span>
        @endif
    </span>
</div>
