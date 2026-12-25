@php
    use App\Enums\OrderStatus;
    use App\Filament\Resources\Orders\Pages\ManageOrders;
    use App\Models\Order;
    use App\Support\TimeAgo;

    $lanes = $this->lanes;
    $counts = $this->laneCounts;
    $columns = [
        'preparing' => ['title' => __('app.lane_preparing'), 'tone' => 'warn', 'icon' => 'heroicon-o-clock', 'empty' => __('app.lane_preparing_empty')],
        'ready' => ['title' => __('app.lane_ready'), 'tone' => 'good', 'icon' => 'heroicon-o-bell-alert', 'empty' => __('app.lane_ready_empty')],
        'collected' => ['title' => __('app.lane_collected'), 'tone' => 'neutral', 'icon' => 'heroicon-o-check-circle', 'empty' => __('app.lane_collected_empty')],
    ];
@endphp

<x-filament-panels::page>
    <section class="card p-4 sm:p-6">
        <h2 class="font-semibold text-ink">{{ __('app.new_order') }}</h2>
        <form wire:submit="submitOrder" class="mt-4 grid grid-cols-[6.5rem_1fr] items-start gap-x-3 gap-y-4 max-[22rem]:grid-cols-1 sm:gap-x-4 md:grid-cols-[8.5rem_1fr_1fr_auto]">
            <div>
                <label for="order-number" class="field-label">{{ __('app.order_number') }}</label>
                <input id="order-number" type="text" inputmode="numeric" autocomplete="off" wire:model="orderNumber" class="field ltr text-start text-lg font-semibold"
                       aria-describedby="order-number-help" @error('orderNumber') aria-invalid="true" @enderror>
                @error('orderNumber')
                    <p class="field-error" role="alert">{{ $message }}</p>
                @else
                    <p id="order-number-help" class="mt-1.5 text-xs leading-relaxed text-muted max-md:sr-only">{{ __('app.order_number_help') }}</p>
                @enderror
            </div>
            <div>
                <label for="order-lookup" class="field-label">{{ __('app.order_lookup') }}</label>
                <input id="order-lookup" type="text" autocomplete="off" wire:model="orderLookup" class="field ltr text-start" placeholder="{{ __('app.phone_placeholder') }}"
                       aria-describedby="order-lookup-help" @error('orderLookup') aria-invalid="true" @enderror>
                @error('orderLookup')
                    <p class="field-error" role="alert">{{ $message }}</p>
                @else
                    <p id="order-lookup-help" class="mt-1.5 text-xs leading-relaxed text-muted">{{ __('app.order_lookup_help') }}</p>
                @enderror
            </div>
            <div class="col-span-full md:col-span-1">
                <label for="order-note" class="field-label">{{ __('app.order_note') }}</label>
                <input id="order-note" type="text" autocomplete="off" wire:model="orderNote" class="field" placeholder="{{ __('app.order_note_placeholder') }}" @error('orderNote') aria-invalid="true" @enderror>
                @error('orderNote')
                    <p class="field-error" role="alert">{{ $message }}</p>
                @enderror
            </div>
            <button type="submit" class="btn btn-primary col-span-full md:col-span-1 md:mt-7">
                @svg('heroicon-m-plus', 'size-5', ['aria-hidden' => 'true'])
                {{ __('app.add_order') }}
            </button>
        </form>
    </section>

    @if ($this->oldOrders > 0)
        <section class="card flex flex-wrap items-center gap-x-4 gap-y-3 p-4 sm:px-6">
            <span class="flex size-10 shrink-0 items-center justify-center rounded-xl bg-warn text-warn-ink" aria-hidden="true">@svg('heroicon-o-archive-box', 'size-5')</span>
            <div class="min-w-0 flex-1 basis-48">
                <h2 class="font-semibold text-ink">{{ trans_choice('app.old_orders', $this->oldOrders, ['count' => $this->oldOrders, 'hours' => Order::CURRENT_HOURS]) }}</h2>
                <p class="mt-0.5 text-sm leading-relaxed text-muted max-sm:sr-only">{{ __('app.old_orders_help') }}</p>
            </div>
            <div class="flex gap-2 max-sm:w-full">
                <button type="button" wire:click="mountAction('closeOldOrders')" class="btn btn-soft min-h-12 max-sm:flex-1">{{ __('app.close_old_orders') }}</button>
                <button type="button" wire:click="$toggle('showOldOrders')" class="btn btn-line min-h-12 max-sm:flex-1">{{ $showOldOrders ? __('app.hide_old_orders') : __('app.show_old_orders') }}</button>
            </div>
        </section>
    @endif

    {{-- Three lanes side by side on wide screens, one at a time on phones. --}}
    <div x-data="{ lane: 'preparing' }" wire:poll.15s="refreshLanes">
        <div class="grid grid-cols-3 gap-1 rounded-control border border-line bg-surface p-1 md:hidden" role="group" aria-label="{{ __('app.orders') }}">
            @foreach ($columns as $key => $column)
                <button type="button" x-on:click="lane = '{{ $key }}'" x-bind:aria-pressed="lane === '{{ $key }}'"
                        x-bind:class="lane === '{{ $key }}' ? 'bg-tint text-tint-ink' : 'text-muted'"
                        class="flex min-h-14 min-w-0 cursor-pointer flex-col items-center justify-center rounded-xl px-1 py-1.5">
                    <span class="text-lg leading-tight font-bold tabular-nums">{{ $counts[$key] }}</span>
                    <span class="text-xs leading-snug font-medium">{{ $column['title'] }}</span>
                </button>
            @endforeach
        </div>

        <div class="mt-5 grid gap-5 md:mt-0 md:grid-cols-3 md:items-start md:gap-4 wide:gap-5">
            @foreach ($columns as $key => $column)
                <section aria-labelledby="lane-{{ $key }}" x-bind:class="lane === '{{ $key }}' || 'max-md:hidden'" class="min-w-0">
                    <h2 id="lane-{{ $key }}" class="mb-3 hidden items-center gap-2 font-semibold text-ink md:flex">
                        <span @class([
                            'flex size-8 items-center justify-center rounded-xl',
                            'bg-warn text-warn-ink' => $column['tone'] === 'warn',
                            'bg-tint text-tint-ink' => $column['tone'] === 'good',
                            'bg-soft text-muted' => $column['tone'] === 'neutral',
                        ]) aria-hidden="true">@svg($column['icon'], 'size-5')</span>
                        {{ $column['title'] }}
                        <span class="text-muted tabular-nums">{{ $counts[$key] }}</span>
                    </h2>

                    <ul class="space-y-3">
                        @forelse ($lanes[$key] as $order)
                            @php
                                $customer = $order->loyaltyCard?->customer;
                                $since = match ($order->status) {
                                    OrderStatus::Ready => $order->ready_at,
                                    OrderStatus::Collected => $order->collected_at,
                                    default => $order->created_at,
                                };
                                $isLate = $order->status === OrderStatus::Preparing && $order->created_at->lte(now()->subMinutes(ManageOrders::LATE_AFTER_MINUTES));
                            @endphp
                            <li wire:key="order-{{ $order->id }}" class="card p-4">
                                <div class="flex items-start justify-between gap-3">
                                    <p @class(['text-2xl leading-none font-bold tabular-nums', 'text-ink' => $key !== 'collected', 'text-muted' => $key === 'collected'])>
                                        <span class="sr-only">{{ __('app.order') }}</span>{{ $order->number }}
                                    </p>
                                    @if ($isLate)
                                        <x-ui.pill tone="warn" icon="heroicon-m-clock">{{ __('app.late_since', ['time' => $since->locale(app()->getLocale())->diffForHumans(syntax: \Carbon\CarbonInterface::DIFF_ABSOLUTE, short: true)]) }}</x-ui.pill>
                                    @else
                                        <span class="text-xs text-muted">{{ TimeAgo::label($since) }}</span>
                                    @endif
                                </div>

                                <p class="mt-2 flex items-center gap-2 text-sm text-ink">
                                    <bdi class="name">{{ $customer?->name ?? __('app.no_card_customer') }}</bdi>
                                    @if ($order->loyaltyCard?->push_subscriptions_count > 0 || $order->loyaltyCard?->notified_passes_count > 0)
                                        <span class="shrink-0 text-link" title="{{ __('app.phone_gets_notice') }}">
                                            @svg('heroicon-m-bell', 'size-4', ['aria-hidden' => 'true'])
                                            <span class="sr-only">{{ __('app.phone_gets_notice') }}</span>
                                        </span>
                                    @endif
                                </p>
                                @if (filled($order->note))
                                    <p class="mt-2 rounded-lg bg-soft px-3 py-2 text-sm leading-relaxed break-words text-muted"><bdi>{{ $order->note }}</bdi></p>
                                @endif

                                @if ($order->status === OrderStatus::Preparing)
                                    <div class="mt-4 flex items-center gap-2">
                                        <button type="button" wire:click="markReady({{ $order->id }})" wire:loading.attr="disabled" wire:target="markReady({{ $order->id }})" class="btn btn-primary min-h-12 flex-1">{{ __('app.mark_ready') }}</button>
                                        <button type="button" wire:click="mountAction('cancelOrder', { order: {{ $order->id }} })" class="btn btn-line min-h-12 px-4 text-sm">{{ __('app.order_cancel') }}</button>
                                    </div>
                                @elseif ($order->status === OrderStatus::Ready)
                                    <div class="mt-4 flex flex-wrap items-center gap-2">
                                        <button type="button" wire:click="markCollected({{ $order->id }})" wire:loading.attr="disabled" wire:target="markCollected({{ $order->id }})" class="btn btn-soft min-h-12 grow whitespace-nowrap md:max-xl:px-3">{{ __('app.mark_collected') }}</button>
                                        <button type="button" wire:click="stepBack({{ $order->id }})" class="btn btn-line min-h-12 px-4 text-sm whitespace-nowrap md:max-xl:grow md:max-xl:px-3">{{ __('app.step_back') }}</button>
                                    </div>
                                @else
                                    <button type="button" wire:click="stepBack({{ $order->id }})" class="btn btn-quiet -ms-3 mt-1 min-h-11 px-3 text-sm">{{ __('app.step_back') }}</button>
                                @endif
                            </li>
                        @empty
                            <li class="rounded-card border border-dashed border-line-strong px-4 py-10 text-center text-sm text-muted">{{ $column['empty'] }}</li>
                        @endforelse
                    </ul>
                    @if ($counts[$key] > $lanes[$key]->count())
                        <p class="mt-3 text-center text-sm text-muted">{{ __('app.lane_newest', ['shown' => $lanes[$key]->count(), 'total' => $counts[$key]]) }}</p>
                    @endif
                </section>
            @endforeach
        </div>
    </div>
</x-filament-panels::page>
