@php
    use App\Filament\Admin\Resources\Merchants\MerchantResource;
    use App\Filament\Admin\Resources\Payments\PaymentResource;
    use App\Support\Money;
    use App\Support\PlatformOverview;
    use App\Support\TimeAgo;

    $filtered = fn (string $filter, array $value): string => MerchantResource::getUrl('index', ['filters' => [$filter => $value]]);
@endphp

<x-filament-panels::page>
    <section class="grid gap-6 rounded-panel bg-mint-200 p-6 text-mint-950 sm:p-8 md:grid-cols-[1fr_auto] md:items-end dark:bg-mint-900 dark:text-mint-50">
        <div class="min-w-0">
            <h1 class="text-sm font-normal">{{ __('app.collected_this_month') }}</h1>
            <p class="mt-1 text-4xl leading-tight font-bold break-words sm:text-5xl">{{ Money::format($collected) }}</p>
            <p class="mt-2 text-sm">{{ __('app.collected_last_month', ['amount' => Money::format($collectedLastMonth)]) }}</p>
        </div>
        <div class="rounded-card bg-white/60 p-4 sm:px-6 dark:bg-mint-950/50">
            <p class="text-sm">{{ __('app.monthly_income') }}</p>
            <p class="mt-1 text-2xl font-bold">{{ Money::format($monthlyIncome) }}</p>
            <p class="mt-0.5 text-sm">{{ __('app.monthly_income_help') }}</p>
        </div>
    </section>

    <div class="grid grid-cols-2 gap-3 sm:gap-4 xl:grid-cols-4">
        <x-ui.stat :label="__('app.stats_shops')" :value="number_format($shops['total'])" :hint="__('app.stats_shops_new', ['count' => number_format($shops['new'])])" icon="heroicon-o-building-storefront" :href="MerchantResource::getUrl()" />
        <x-ui.stat :label="__('app.stats_active')" :value="number_format($shops['active'])" :hint="__('app.stats_active_help')" icon="heroicon-o-check-circle" :href="$filtered('status', ['value' => 'active'])" />
        <x-ui.stat :label="__('app.stats_trial')" :value="number_format($shops['trial'])" :hint="__('app.stats_trial_help')" icon="heroicon-o-clock" tone="info" :href="$filtered('status', ['value' => 'trial'])" />
        <x-ui.stat :label="__('app.stats_suspended')" :value="number_format($shops['suspended'])" :hint="__('app.stats_suspended_help')" icon="heroicon-o-pause-circle" tone="bad" :href="$filtered('status', ['value' => 'suspended'])" />
    </div>

    <div class="grid gap-5 wide:grid-cols-3">
        <div class="flex min-w-0 flex-col gap-5 wide:col-span-2">
            <x-ui.card :title="__('app.shops_ending_soon')" :description="trans_choice('app.shops_ending_soon_help', \App\Models\Merchant::ENDING_SOON_DAYS, ['count' => \App\Models\Merchant::ENDING_SOON_DAYS])" flush>
                @if ($endingSoon->isEmpty())
                    <x-ui.empty icon="heroicon-o-check-circle" :title="__('app.none_ending_soon')" :text="__('app.none_ending_soon_help')" />
                @else
                    <ul class="mt-3">
                        @foreach ($endingSoon as $shop)
                            <li class="border-t border-line">
                                <a href="{{ MerchantResource::getUrl('view', ['record' => $shop]) }}" class="flex items-center gap-3 px-5 py-4 hover:bg-soft sm:px-6">
                                    <x-ui.avatar :name="$shop->name" :image="$shop->logoUrl()" />
                                    <span class="min-w-0 flex-1">
                                        <bdi class="name font-medium text-ink">{{ $shop->name }}</bdi>
                                        <span class="block text-sm text-muted">{{ $shop->status->label() }} · {{ Money::format($shop->monthlyAmount($shop->branches_count)) }}</span>
                                    </span>
                                    <x-ui.pill :tone="$shop->daysLeft() <= 3 ? 'bad' : 'warn'">{{ MerchantResource::daysLabel($shop) }}</x-ui.pill>
                                </a>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </x-ui.card>

            <x-ui.card :title="__('app.collected_by_month')" class="flex-1">
                @if (collect($months)->sum('value') > 0)
                    <x-ui.columns :rows="$months" :label="__('app.collected_by_month')" :unit="__('app.currency')" :column="__('app.month')" :decimals="3" height="h-44 sm:h-52 lg:h-72" />
                @else
                    <x-ui.empty icon="heroicon-o-banknotes" :title="__('app.no_payments')" :text="__('app.payments_empty_help')" class="py-6" />
                @endif
            </x-ui.card>
        </div>

        <div class="grid min-w-0 items-start gap-5 md:grid-cols-2 wide:grid-cols-1">
            <x-ui.card :title="__('app.recent_payments')" flush>
                <x-slot:actions>
                    <a href="{{ PaymentResource::getUrl() }}" class="inline-flex min-h-11 items-center text-sm font-semibold text-link hover:underline">{{ __('app.view_all') }}</a>
                </x-slot:actions>
                @if ($payments->isEmpty())
                    <p class="px-5 pt-1 pb-6 text-sm leading-relaxed text-muted sm:px-6">{{ __('app.payments_empty_help') }}</p>
                @else
                    <ul class="mt-2">
                        @foreach ($payments as $payment)
                            <li class="flex items-center justify-between gap-3 border-t border-line px-5 py-3 sm:px-6">
                                <span class="min-w-0">
                                    <bdi class="name font-medium text-ink">{{ $payment->merchant?->name ?? __('app.deleted_shop') }}</bdi>
                                    <span class="block text-sm text-muted">{{ $payment->paid_on->locale(app()->getLocale())->isoFormat('D MMMM') }}</span>
                                </span>
                                <span class="shrink-0 font-semibold text-ink">{{ Money::format($payment->amount) }}</span>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </x-ui.card>

            <x-ui.card :title="__('app.new_shops')" flush>
                @if ($newShops->isEmpty())
                    <p class="px-5 pt-1 pb-6 text-sm leading-relaxed text-muted sm:px-6">{{ __('app.no_shops_help') }}</p>
                @else
                    <ul class="mt-3">
                        @foreach ($newShops as $shop)
                            <li class="border-t border-line">
                                <a href="{{ MerchantResource::getUrl('view', ['record' => $shop]) }}" class="flex items-center gap-3 px-5 py-3 hover:bg-soft sm:px-6">
                                    <x-ui.avatar :name="$shop->name" :image="$shop->logoUrl()" />
                                    <span class="min-w-0">
                                        <bdi class="name font-medium text-ink">{{ $shop->name }}</bdi>
                                        <span class="block text-sm text-muted">{{ TimeAgo::label($shop->created_at) }}</span>
                                    </span>
                                </a>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </x-ui.card>
        </div>
    </div>
</x-filament-panels::page>
