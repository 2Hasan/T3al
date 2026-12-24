@php
    use App\Support\Money;
    use App\Support\PlanFeatures;

    $plan = $getRecord();
    $features = array_intersect(PlanFeatures::keys(), $plan->features ?? []);
@endphp

<div class="flex w-full flex-col gap-4">
    <div class="flex flex-wrap items-center justify-between gap-2">
        <h2 class="text-lg font-semibold break-words text-ink">{{ $plan->label() }}</h2>
        @if ($plan->is_active)
            <x-ui.pill tone="good">{{ __('app.plan_is_offered') }}</x-ui.pill>
        @else
            <x-ui.pill>{{ __('app.plan_is_hidden') }}</x-ui.pill>
        @endif
    </div>

    <p class="text-ink">
        <span class="text-3xl font-bold">{{ Money::format($plan->price_per_branch) }}</span>
        <span class="block text-sm text-muted">{{ __('app.per_branch_monthly') }}</span>
    </p>

    <ul class="space-y-2 text-sm">
        @foreach (PlanFeatures::options() as $key => $label)
            @php($included = in_array($key, $features, true))
            <li @class(['flex items-center gap-2.5', 'text-ink' => $included, 'text-muted' => ! $included])>
                @svg($included ? 'heroicon-m-check' : 'heroicon-m-minus', $included ? 'size-5 shrink-0 text-link' : 'size-5 shrink-0', ['aria-hidden' => 'true'])
                <span>{{ $label }}</span>
                @unless ($included)
                    <span class="sr-only">{{ __('app.not_included') }}</span>
                @endunless
            </li>
        @endforeach
    </ul>

    <p class="border-t border-line pt-3 text-sm text-muted">{{ trans_choice('app.shops_count', $plan->merchants_count, ['count' => $plan->merchants_count]) }}</p>
</div>
