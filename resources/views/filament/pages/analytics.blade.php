@php
    use App\Filament\Resources\LoyaltyCards\LoyaltyCardResource;
    use App\Support\ShopAnalytics;

    $totals = $figures['totals'];
    $previous = $figures['previous'];
    $canOpenCustomers = LoyaltyCardResource::canAccess();
    $busiestDay = collect($figures['weekdays'])->sortByDesc('value')->first();
    $busiestHour = collect($figures['hours'])->sortByDesc('value')->first();
@endphp

<x-filament-panels::page>
    <div class="flex w-full rounded-control border border-line bg-surface p-1 sm:w-fit" role="group" aria-label="{{ __('app.period') }}">
        @foreach (ShopAnalytics::PERIODS as $days)
            <button type="button" wire:click="$set('period', {{ $days }})" aria-pressed="{{ $this->period === $days ? 'true' : 'false' }}"
                @class([
                    'min-h-11 flex-1 cursor-pointer rounded-xl px-1 text-sm font-medium whitespace-nowrap max-[22rem]:text-[0.8125rem] sm:px-5 transition-colors',
                    'bg-tint font-semibold text-tint-ink' => $this->period === $days,
                    'text-muted hover:text-ink' => $this->period !== $days,
                ])>{{ __('app.last_'.$days.'_days') }}</button>
        @endforeach
    </div>

    @if ($totals['visits'] === 0)
        <x-ui.card>
            <x-ui.empty icon="heroicon-o-chart-bar" :title="__('app.analytics_empty')" :text="__('app.analytics_empty_help')" />
        </x-ui.card>

        @if ($figures['absent_customers']->isNotEmpty())
            @include('filament.partials.absent-customers', ['customers' => $figures['absent_customers']])
        @endif
    @else
        <div class="space-y-5 transition-opacity" wire:loading.class="opacity-50" wire:target="period">
            <dl class="grid grid-cols-2 gap-3 sm:gap-4 md:grid-cols-3">
                @foreach ([
                    'stamps' => __('app.stamps'),
                    'visits' => __('app.visits'),
                    'redemptions' => __('app.redemptions'),
                    'active_customers' => __('app.active_customers'),
                    'new_customers' => __('app.new_customers'),
                ] as $key => $label)
                    <div class="card min-w-0 p-4 sm:p-5">
                        <dt class="text-sm text-muted">{{ $label }}</dt>
                        <dd class="mt-2 text-2xl font-bold text-ink tabular-nums sm:text-3xl">{{ number_format($totals[$key]) }}</dd>
                        <dd class="mt-1"><x-ui.change :now="$totals[$key]" :before="$previous[$key]" :period="__('app.previous_period')" class="text-xs sm:text-sm" /></dd>
                    </div>
                @endforeach
                <div class="card min-w-0 p-4 sm:p-5">
                    <dt class="text-sm text-muted">{{ __('app.returning_customers') }}</dt>
                    <dd class="mt-2 text-2xl font-bold text-ink tabular-nums sm:text-3xl">{{ $figures['returning_rate'] }}%</dd>
                    <dd class="mt-1 text-xs text-muted sm:text-sm">{{ __('app.returning_customers_help') }}</dd>
                </div>
            </dl>

            <x-ui.card :title="$figures['by_week'] ? __('app.stamps_by_week') : __('app.stamps_by_day')">
                <x-ui.columns :rows="$figures['timeline']" :label="__('app.stamps')" :unit="__('app.stamp_unit')" :column="$figures['by_week'] ? __('app.week') : __('app.day')" highlight="max" />
            </x-ui.card>

            <div class="grid gap-5 md:grid-cols-2">
                <x-ui.card :title="__('app.busy_days')" :description="__('app.busy_days_text', ['day' => $busiestDay['title']])">
                    <x-ui.columns :rows="$figures['weekdays']" :label="__('app.busy_days')" :unit="__('app.visits_per_day')" :column="__('app.day')" highlight="max" :decimals="1" />
                </x-ui.card>

                <x-ui.card :title="__('app.busy_hours')" :description="__('app.busy_hours_text', ['hour' => $busiestHour['title']])">
                    <x-ui.columns :rows="$figures['hours']" :label="__('app.busy_hours')" :unit="__('app.visit_unit')" :column="__('app.hour')" highlight="max" />
                </x-ui.card>
            </div>

            <div class="grid items-start gap-5 md:grid-cols-2">
                <x-ui.card :title="__('app.top_customers')" :description="__('app.top_customers_help')" flush>
                    <ol class="mt-4">
                        @foreach ($figures['top_customers'] as $row)
                            <li class="flex items-center gap-3 border-t border-line px-5 py-3 sm:px-6">
                                <span class="w-4 shrink-0 text-center text-sm font-semibold text-muted">{{ $loop->iteration }}</span>
                                <x-ui.avatar :name="$row['card']->customer->name" />
                                @if ($canOpenCustomers)
                                    <a href="{{ LoyaltyCardResource::getUrl('view', ['record' => $row['card']]) }}" class="flex min-h-11 min-w-0 flex-1 items-center font-medium text-ink hover:text-link"><bdi class="name">{{ $row['card']->customer->name }}</bdi></a>
                                @else
                                    <span class="min-w-0 flex-1"><bdi class="name font-medium text-ink">{{ $row['card']->customer->name }}</bdi></span>
                                @endif
                                <span class="shrink-0 text-end text-sm text-muted">
                                    <span class="block font-semibold text-ink">{{ trans_choice('app.visits_count', $row['visits'], ['count' => $row['visits']]) }}</span>
                                    {{ trans_choice('app.stamps_count', $row['stamps'], ['count' => $row['stamps']]) }}
                                </span>
                            </li>
                        @endforeach
                    </ol>
                </x-ui.card>

                @include('filament.partials.absent-customers', ['customers' => $figures['absent_customers']])
            </div>
        </div>
    @endif
</x-filament-panels::page>
