@php
    use App\Enums\MerchantStatus;
    use App\Support\Money;

    $running = $shop->isOperational();
    [$tone, $status] = match (true) {
        ! $running => ['bad', __('app.status_suspended')],
        $shop->status === MerchantStatus::Trial => ['info', __('app.status_trial')],
        default => ['good', __('app.status_active')],
    };
@endphp

<x-filament-panels::page>
    <div class="grid items-start gap-5 md:grid-cols-2 md:grid-rows-[auto_auto_1fr] wide:grid-cols-3 wide:grid-rows-[auto_1fr]">
        <section class="min-w-0 rounded-panel bg-mint-200 p-6 text-mint-950 sm:p-8 md:col-span-2 dark:bg-mint-900 dark:text-mint-50">
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div class="min-w-0">
                    <p class="text-sm">{{ __('app.current_plan') }}</p>
                    <h2 class="mt-1 text-2xl font-bold break-words">{{ $plan?->label() ?? __('app.no_plan') }}</h2>
                </div>
                <x-ui.pill :tone="$tone">{{ $status }}</x-ui.pill>
            </div>

            <dl class="mt-6 grid grid-cols-2 gap-5">
                <div>
                    <dt class="text-sm">{{ $running ? __('app.period_left') : __('app.period_ended_on') }}</dt>
                    <dd class="mt-1">
                        <span class="block text-2xl font-bold">
                            @if ($daysLeft === null)
                                {{ __('app.no_end') }}
                            @elseif ($running)
                                {{ trans_choice('app.days_count', max(0, $daysLeft), ['count' => max(0, $daysLeft)]) }}
                            @else
                                {{ $endsOn }}
                            @endif
                        </span>
                        @if ($running && $endsOn)
                            <span class="mt-0.5 block text-sm">{{ __('app.ends_on', ['date' => $endsOn]) }}</span>
                        @endif
                    </dd>
                </div>
                @if ($plan)
                    <div>
                        <dt class="text-sm">{{ __('app.monthly_amount') }}</dt>
                        <dd class="mt-1">
                            <span class="block text-2xl font-bold">{{ Money::format($monthly) }}</span>
                            <span class="mt-0.5 block text-sm">{{ __('app.price_breakdown', ['price' => Money::format($plan->price_per_branch), 'branches' => trans_choice('app.branches_count', max(1, $branches), ['count' => max(1, $branches)])]) }}</span>
                        </dd>
                    </div>
                @endif
            </dl>
        </section>

        {{-- On tablets these two cards stand on the page's own grid, with the history under the second. --}}
        <div class="flex min-w-0 flex-col gap-5 md:max-wide:contents wide:row-span-2">
            <x-ui.card :title="__('app.how_to_pay')" class="md:max-wide:row-span-2">
                @include('filament.partials.how-to-pay')
            </x-ui.card>

            @if ($plan)
                <x-ui.card :title="__('app.your_plan_includes')">
                    <ul class="space-y-3 text-sm">
                        @foreach ($features as $key => $label)
                            @php($included = $plan->includes($key))
                            <li @class(['flex items-center gap-2.5', 'text-ink' => $included, 'text-muted' => ! $included])>
                                @svg($included ? 'heroicon-m-check-circle' : 'heroicon-m-minus-circle', $included ? 'size-5 shrink-0 text-link' : 'size-5 shrink-0', ['aria-hidden' => 'true'])
                                <span>{{ $label }}</span>
                                @unless ($included)
                                    <span class="sr-only">{{ __('app.not_included') }}</span>
                                @endunless
                            </li>
                        @endforeach
                    </ul>
                </x-ui.card>
            @endif
        </div>

        <x-ui.card :title="__('app.payment_history')" class="wide:col-span-2" flush>
            @if ($payments->isEmpty())
                <x-ui.empty icon="heroicon-o-banknotes" :title="__('app.no_payments')" :text="__('app.no_payments_owner')" />
            @else
                <ul class="mt-3">
                    @foreach ($payments as $payment)
                        <li class="flex items-center justify-between gap-4 border-t border-line px-5 py-4 sm:px-6">
                            <div class="min-w-0">
                                <p class="font-medium text-ink">{{ $payment->paid_on->locale(app()->getLocale())->isoFormat('D MMMM YYYY') }}</p>
                                <p class="one-line text-sm text-muted">
                                    {{ trans_choice('app.months_count', $payment->months, ['count' => $payment->months]) }}@if ($payment->reference) · <bdi>{{ $payment->reference }}</bdi>@endif
                                </p>
                            </div>
                            <p class="shrink-0 font-semibold text-ink">{{ Money::format($payment->amount) }}</p>
                        </li>
                    @endforeach
                </ul>
            @endif
        </x-ui.card>
    </div>

    @if ($otherPlans->isNotEmpty())
        @php($alone = $otherPlans->count() === 1)
        <section>
            <h2 class="text-lg font-semibold text-ink">{{ $alone ? __('app.other_plan') : __('app.other_plans') }}</h2>
            <div @class(['mt-4 grid gap-4', 'md:grid-cols-2' => ! $alone, 'xl:grid-cols-3' => $otherPlans->count() > 2])>
                @foreach ($otherPlans as $other)
                    <div @class(['card flex flex-col gap-5 p-5 sm:p-6', 'md:flex-row md:items-center md:gap-10' => $alone])>
                        <div class="min-w-0 shrink-0">
                            <h3 class="font-semibold break-words text-ink">{{ $other->label() }}</h3>
                            <p class="mt-1 text-2xl font-bold text-ink">{{ Money::format($other->price_per_branch) }}</p>
                            <p class="text-sm text-muted">{{ __('app.per_branch_monthly') }}</p>
                        </div>
                        <ul @class(['flex-1 gap-2.5 text-sm text-ink', 'space-y-2.5' => ! $alone, 'grid sm:grid-cols-[repeat(auto-fit,minmax(9rem,1fr))]' => $alone])>
                            @foreach ($features as $key => $label)
                                @if ($other->includes($key))
                                    <li class="flex items-center gap-2.5">@svg('heroicon-m-check', 'size-5 shrink-0 text-link', ['aria-hidden' => 'true']) {{ $label }}</li>
                                @endif
                            @endforeach
                        </ul>
                        @if ($isTrial)
                            <button type="button" wire:click="mountAction('tryPlan', { plan: {{ $other->id }} })" wire:loading.attr="disabled" class="btn btn-soft shrink-0">
                                {{ __('app.try_plan') }}<span class="sr-only">: {{ $other->label() }}</span>
                            </button>
                        @elseif ($url = $this->changePlanUrl($other))
                            <a href="{{ $url }}" target="_blank" rel="noopener noreferrer" class="btn btn-soft shrink-0">{{ __('app.ask_for_plan') }}</a>
                        @endif
                    </div>
                @endforeach
            </div>
        </section>
    @endif
</x-filament-panels::page>
