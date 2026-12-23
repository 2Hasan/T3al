@php
    use App\Support\Money;

    // The "every plan" panel closes the row beside one or two plans, and sits under three or more.
    $besidePlans = $plans->count() < 3;
@endphp

<x-home.section id="pricing" :title="__('app.pricing_title')" :text="trans_choice('app.pricing_text', $trialDays, ['count' => $trialDays])">
    <ul @class(['grid gap-5 md:grid-cols-2', 'lg:grid-cols-3' => $plans->count() > 1])>
        @foreach ($plans as $plan)
            <li class="reveal card flex flex-col p-6 sm:p-8" style="--d: {{ $loop->index * 90 }}ms">
                <h3 class="text-xl font-semibold break-words">{{ $plan->label() }}</h3>
                <p class="mt-4 flex flex-wrap items-baseline gap-x-2">
                    <span class="text-4xl font-bold">{{ Money::format($plan->price_per_branch) }}</span>
                    <span class="text-muted">{{ __('app.per_branch_monthly') }}</span>
                </p>
                <ul class="mt-6 flex-1 space-y-3 border-t border-line pt-6">
                    @foreach ($features as $key => $label)
                        @php($included = $plan->includes($key))
                        <li @class(['flex items-center gap-2.5', 'text-muted' => ! $included])>
                            @svg($included ? 'heroicon-m-check-circle' : 'heroicon-m-minus', $included ? 'size-5 shrink-0 text-accent' : 'size-5 shrink-0', ['aria-hidden' => 'true'])
                            {{ $label }}
                            @unless ($included)
                                <span class="sr-only">({{ __('app.not_included') }})</span>
                            @endunless
                        </li>
                    @endforeach
                </ul>
                <a href="{{ $loginUrl ? route('filament.merchant.auth.register', ['plan' => $plan->slug]) : $startUrl }}" class="btn btn-soft mt-8 w-full">{{ $loginUrl ? __('app.pricing_start') : __('app.nav_dashboard') }}<span class="sr-only">: {{ $plan->label() }}</span></a>
            </li>
        @endforeach

        <li @class(['reveal rounded-card bg-mint-100 p-6 sm:p-8', 'md:col-span-2 lg:col-span-1' => $plans->count() === 2, 'md:col-span-full' => ! $besidePlans])>
            <h3 class="text-xl font-semibold">{{ __('app.every_plan_title') }}</h3>
            <ul @class(['mt-6 gap-4', 'space-y-4' => $besidePlans, 'grid sm:grid-cols-2 lg:grid-cols-4' => ! $besidePlans])>
                @foreach ([
                    'heroicon-o-users' => 'every_plan_1',
                    'heroicon-o-identification' => 'every_plan_2',
                    'heroicon-o-device-phone-mobile' => 'every_plan_3',
                    'heroicon-o-language' => 'every_plan_4',
                ] as $icon => $line)
                    <li class="flex items-start gap-3">
                        @svg($icon, 'mt-0.5 size-6 shrink-0 text-accent', ['aria-hidden' => 'true'])
                        <span class="leading-relaxed">{{ __('app.'.$line) }}</span>
                    </li>
                @endforeach
            </ul>
        </li>
    </ul>
</x-home.section>
