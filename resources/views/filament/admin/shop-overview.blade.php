@php
    use App\Enums\MerchantStatus;
    use App\Filament\Admin\Resources\Merchants\MerchantResource;
    use App\Support\Money;
    use App\Support\PlanFeatures;
    use App\Support\TimeAgo;

    /** @var \App\Models\Merchant $shop */
    $shop = $getRecord()->loadMissing(['plan', 'owners', 'branches']);
    $stamps = (int) $shop->cardActivities()->counted()->where('type', \App\Enums\CardActivityType::Stamp)->where('created_at', '>=', now()->subDays(30))->sum('quantity');
    $lastActivity = $shop->cardActivities()->latest('id')->value('created_at');
    $tone = match ($shop->status) {
        MerchantStatus::Active => 'good',
        MerchantStatus::Trial => 'info',
        MerchantStatus::Suspended => 'bad',
    };
@endphp

<div class="grid gap-5 wide:grid-cols-3">
    <div class="flex flex-col gap-5 wide:col-span-2">
        <dl class="grid grid-cols-2 gap-3 sm:gap-4 md:max-wide:grid-cols-4 xl:grid-cols-4">
            @foreach ([
                [__('app.customers'), number_format($shop->loyaltyCards()->count())],
                [__('app.stamps_last_30'), number_format($stamps)],
                [__('app.team'), number_format($shop->users()->count())],
                [__('app.last_activity'), $lastActivity === null ? '—' : TimeAgo::label($lastActivity)],
            ] as [$label, $value])
                <div class="card flex flex-col justify-between gap-2 p-4">
                    <dt class="text-sm text-muted">{{ $label }}</dt>
                    <dd class="text-xl font-bold text-ink">{{ $value }}</dd>
                </div>
            @endforeach
        </dl>

        <x-ui.card :title="__('app.section_shop')" class="flex-1">
            <dl class="grid gap-x-6 gap-y-5 sm:grid-cols-2">
                <div class="min-w-0">
                    <dt class="text-sm text-muted">{{ __('app.owners') }}</dt>
                    @forelse ($shop->owners as $owner)
                        <dd class="mt-1 min-w-0">
                            <span class="block font-medium text-ink">{{ $owner->name }}</span>
                            <a href="mailto:{{ $owner->email }}" class="ltr -my-2.5 inline-block max-w-full truncate py-2.5 text-sm text-link hover:underline">{{ $owner->email }}</a>
                        </dd>
                    @empty
                        <dd class="mt-1 text-ink">{{ __('app.no_owner') }}</dd>
                    @endforelse
                </div>
                <div class="min-w-0">
                    <dt class="text-sm text-muted">{{ __('app.branches') }}</dt>
                    <dd class="mt-1 font-medium text-ink">{{ $shop->branches->pluck('name')->join(__('app.list_separator')) ?: '—' }}</dd>
                </div>
                <div>
                    <dt class="text-sm text-muted">{{ __('app.joined') }}</dt>
                    <dd class="mt-1 font-medium text-ink">{{ $shop->created_at->locale(app()->getLocale())->isoFormat('D MMMM YYYY') }}</dd>
                </div>
                <div class="min-w-0">
                    <dt class="text-sm text-muted">{{ __('app.panel_address') }}</dt>
                    <dd class="ltr mt-1 inline-block max-w-full truncate font-medium text-ink">/app/{{ $shop->slug }}</dd>
                </div>
            </dl>
        </x-ui.card>
    </div>

    <x-ui.card :title="__('app.section_billing')">
        <x-slot:actions>
            <x-ui.pill :tone="$tone">{{ $shop->status->label() }}</x-ui.pill>
        </x-slot:actions>

        <p class="text-3xl font-bold text-ink">{{ Money::format($shop->monthlyAmount($shop->branches->count())) }}</p>
        <p class="mt-1 text-sm text-muted">
            {{ $shop->plan === null
                ? __('app.no_plan')
                : __('app.price_breakdown', ['price' => Money::format($shop->plan->price_per_branch), 'branches' => trans_choice('app.branches_count', $shop->branches->count(), ['count' => $shop->branches->count()])]) }}
        </p>

        <dl class="mt-5 divide-y divide-line border-t border-line">
            <div class="flex items-center justify-between gap-4 py-3">
                <dt class="text-sm text-muted">{{ __('app.plan') }}</dt>
                <dd class="font-medium text-ink">{{ $shop->plan?->label() ?? __('app.no_plan') }}</dd>
            </div>
            <div class="flex items-center justify-between gap-4 py-3">
                <dt class="text-sm text-muted">{{ __('app.period_ends') }}</dt>
                <dd class="text-end font-medium text-ink">
                    {{ $shop->periodEndLabel() ?? __('app.no_end') }}
                    @if ($label = MerchantResource::daysLabel($shop))
                        <span class="block text-sm font-normal text-muted">{{ $label }}</span>
                    @endif
                </dd>
            </div>
        </dl>

        @if ($shop->plan)
            <ul class="mt-3 grid gap-2 text-sm md:max-wide:grid-cols-4">
                @foreach (PlanFeatures::options() as $key => $feature)
                    @php($included = $shop->hasFeature($key))
                    <li @class(['flex items-center gap-2.5', 'text-ink' => $included, 'text-muted' => ! $included])>
                        @svg($included ? 'heroicon-m-check' : 'heroicon-m-minus', $included ? 'size-5 shrink-0 text-link' : 'size-5 shrink-0', ['aria-hidden' => 'true'])
                        <span>{{ $feature }}</span>
                        @unless ($included)
                            <span class="sr-only">{{ __('app.not_included') }}</span>
                        @endunless
                    </li>
                @endforeach
            </ul>
        @endif
    </x-ui.card>
</div>
