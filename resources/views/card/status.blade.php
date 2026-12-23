@php
    use App\Enums\OrderStatus;
@endphp

{{-- What the customer wants to know first: their order, then their stamps. --}}
@foreach ($orders as $order)
    @if ($order->status === OrderStatus::Ready)
        <div class="flex items-center gap-4 rounded-card bg-accent p-5 text-accent-ink">
            @svg('heroicon-o-bell-alert', 'size-8 shrink-0', ['aria-hidden' => 'true'])
            <p class="min-w-0 flex-1">
                <span class="block text-lg leading-snug font-bold">{{ __('app.your_order_ready') }}</span>
                <span class="block text-sm">{{ __('app.your_order_ready_text') }}</span>
            </p>
            <p class="shrink-0 text-end">
                <span class="block text-xs">{{ __('app.order_number') }}</span>
                <span class="block text-3xl leading-tight font-bold tabular-nums">{{ $order->number }}</span>
            </p>
        </div>
    @else
        <div class="card flex items-center gap-4 p-4">
            <span class="flex size-11 shrink-0 items-center justify-center rounded-2xl bg-warn text-warn-ink" aria-hidden="true">@svg('heroicon-o-clock', 'size-6')</span>
            <p class="min-w-0 flex-1">
                <span class="block font-semibold">{{ __('app.your_order_preparing') }}</span>
                <span class="block text-sm text-muted">{{ __('app.your_order_preparing_text') }}</span>
            </p>
            <p class="shrink-0 text-end">
                <span class="block text-xs text-muted">{{ __('app.order_number') }}</span>
                <span class="block text-2xl leading-tight font-bold tabular-nums">{{ $order->number }}</span>
            </p>
        </div>
    @endif
@endforeach

@if ($card->rewards_available > 0)
    <div class="flex items-center gap-4 rounded-card bg-warn p-4 text-warn-ink">
        @svg('heroicon-o-gift', 'size-7 shrink-0', ['aria-hidden' => 'true'])
        <p class="min-w-0">
            <span class="block font-semibold">{{ trans_choice('app.you_have_rewards', $card->rewards_available, ['count' => $card->rewards_available]) }}</span>
            <span class="block text-sm leading-relaxed">{{ __('app.you_have_rewards_text', ['reward' => $program->reward_label]) }}</span>
        </p>
    </div>
@endif

<x-loyalty-card
    :shop="$shop->name"
    :logo="$shop->logoUrl()"
    :program="$program->name"
    :reward="$program->reward_label"
    :required="$program->stamps_required"
    :stamps="$card->stamps"
    :customer="$card->customer->name"
    :background="$program->background_color"
    :foreground="$program->foreground_color"
    :label="$program->label_color"
    :icon="$program->stamp_icon"
/>
