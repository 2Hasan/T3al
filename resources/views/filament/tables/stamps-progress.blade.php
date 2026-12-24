@php
    $card = $getRecord();
    $required = max(1, $card->loyaltyProgram->stamps_required);
@endphp

<div class="flex w-full min-w-32 items-center gap-3 py-1 sm:px-3">
    <span class="h-2 min-w-16 flex-1 overflow-hidden rounded-full bg-tint" aria-hidden="true">
        <span class="block h-full rounded-full bg-accent" style="width: {{ min(100, round($card->stamps / $required * 100)) }}%;"></span>
    </span>
    <span class="shrink-0 text-sm text-ink tabular-nums" dir="ltr">{{ $card->stamps }}/{{ $required }}</span>
</div>
