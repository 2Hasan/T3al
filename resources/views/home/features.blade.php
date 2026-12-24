@php
    $palettes = \App\Support\CardPalette::all();
    $week = [34, 41, 38, 46, 72, 88, 57];
    $days = collect(range(0, 6))->map(fn (int $day): string => now()->startOfWeek(\Carbon\CarbonInterface::SUNDAY)->addDays($day)->locale(app()->getLocale())->isoFormat('dd'));
@endphp

<div class="border-y border-line bg-surface">
    <x-home.section id="features" :title="__('app.features_title')" :text="__('app.features_text')">
        <div class="grid gap-5 lg:grid-cols-6">
            {{-- Orders --}}
            <article class="reveal grid overflow-hidden rounded-panel bg-mint-100 sm:grid-cols-2 lg:col-span-6">
                <div class="p-6 sm:p-10">
                    <h3 class="text-2xl leading-snug font-bold">{{ __('app.home_orders_title') }}</h3>
                    <p class="mt-3 leading-relaxed">{{ __('app.home_orders_text') }}</p>
                    <ul class="mt-5 space-y-2.5">
                        @foreach (['home_orders_1', 'home_orders_2', 'home_orders_3'] as $line)
                            <li class="flex items-start gap-2.5">@svg('heroicon-m-check-circle', 'mt-1 size-5 shrink-0 text-accent', ['aria-hidden' => 'true']) {{ __('app.'.$line) }}</li>
                        @endforeach
                    </ul>
                </div>
                <div class="flex items-end px-6 sm:px-0 sm:pe-10 sm:pt-10" aria-hidden="true">
                    <div class="grid w-full grid-cols-[3fr_2fr] gap-3 rounded-t-card border-x-8 border-t-8 border-mint-950 bg-canvas p-3 sm:p-4">
                        <div class="rounded-card bg-mint-800 p-3 text-white sm:p-4">
                            <p class="text-sm font-semibold">{{ __('app.lane_ready') }}</p>
                            <div class="mt-3 grid gap-2 pb-6 text-2xl font-bold tabular-nums min-[22rem]:grid-cols-2 sm:text-3xl">
                                <span class="rounded-xl bg-white py-3 text-center text-mint-950">25</span>
                                <span class="rounded-xl bg-white py-3 text-center text-mint-950">23</span>
                            </div>
                        </div>
                        <div class="rounded-card border border-line bg-surface p-3 sm:p-4">
                            <p class="one-line text-sm font-semibold">{{ __('app.lane_preparing') }}</p>
                            <div class="mt-3 grid gap-2 text-xl font-bold tabular-nums">
                                <span class="rounded-xl bg-warn py-2 text-center text-warn-ink">26</span>
                                <span class="rounded-xl bg-warn py-2 text-center text-warn-ink">27</span>
                            </div>
                        </div>
                    </div>
                </div>
            </article>

            {{-- Card design --}}
            <article class="reveal card flex flex-col p-6 lg:col-span-3">
                <h3 class="text-xl font-bold">{{ __('app.home_design_title') }}</h3>
                <p class="mt-2 leading-relaxed text-muted">{{ __('app.home_design_text') }}</p>
                <div class="mt-6 grid flex-1 grid-cols-4 content-end gap-3" aria-hidden="true">
                    @foreach (['forest' => 'smile', 'mint' => 'heart', 'coffee' => 'coffee', 'berry' => 'cake', 'night' => 'star', 'sun' => 'burger', 'sky' => 'bolt', 'charcoal' => 'scissors'] as $palette => $icon)
                        <span class="flex aspect-[4/3] items-center justify-center rounded-2xl" style="background-color: {{ $palettes[$palette]['background'] }};">
                            <span class="flex size-9 items-center justify-center rounded-full sm:size-11" style="background-color: {{ $palettes[$palette]['foreground'] }}; color: {{ $palettes[$palette]['background'] }};"><x-stamp-icon :name="$icon" class="size-[58%]" /></span>
                        </span>
                    @endforeach
                </div>
            </article>

            {{-- Offers --}}
            <article class="reveal card flex flex-col p-6 lg:col-span-3" style="--d: 90ms">
                <h3 class="text-xl font-bold">{{ __('app.home_offers_title') }}</h3>
                <p class="mt-2 leading-relaxed text-muted">{{ __('app.home_offers_text') }}</p>
                <ul class="mt-6 grid flex-1 content-end gap-2.5">
                    @foreach (['heroicon-o-sparkles' => 'home_offer_1', 'heroicon-o-arrow-path' => 'home_offer_2', 'heroicon-o-cake' => 'home_offer_3'] as $icon => $line)
                        <li class="flex items-center gap-3 rounded-control bg-soft px-4 py-3">
                            @svg($icon, 'size-5 shrink-0 text-link', ['aria-hidden' => 'true'])
                            <span class="font-medium">{{ __('app.'.$line) }}</span>
                        </li>
                    @endforeach
                </ul>
            </article>

            {{-- Analytics --}}
            <article class="reveal card flex flex-col p-6 lg:col-span-3">
                <h3 class="text-xl font-bold">{{ __('app.home_analytics_title') }}</h3>
                <p class="mt-2 leading-relaxed text-muted">{{ __('app.home_analytics_text') }}</p>
                <div class="mt-6 flex flex-1 items-end gap-2" aria-hidden="true">
                    @foreach ($week as $value)
                        <span class="flex-1 text-center text-xs text-muted">
                            <span class="mx-auto block max-w-6 rounded-t-[4px] {{ $value === max($week) ? 'bg-chart' : 'bg-mint-300' }}" style="height: {{ $value }}px;"></span>
                            <span class="mt-2 block border-t border-line pt-2">{{ $days[$loop->index] }}</span>
                        </span>
                    @endforeach
                </div>
            </article>

            {{-- Team --}}
            <article class="reveal card flex flex-col p-6 lg:col-span-3" style="--d: 90ms">
                <h3 class="text-xl font-bold">{{ __('app.home_team_title') }}</h3>
                <p class="mt-2 leading-relaxed text-muted">{{ __('app.home_team_text') }}</p>
                <ul class="mt-6 grid flex-1 content-end gap-2.5">
                    @foreach (['owner' => 'home_team_owner', 'cashier' => 'home_team_cashier'] as $role => $line)
                        <li class="flex items-center gap-3 rounded-control bg-soft px-4 py-3">
                            <x-ui.pill :tone="$role === 'owner' ? 'good' : 'info'">{{ __('app.'.$role) }}</x-ui.pill>
                            <span class="min-w-0">{{ __('app.'.$line) }}</span>
                        </li>
                    @endforeach
                </ul>
            </article>

            @if ($walletsAvailable)
                <article class="reveal card flex items-start gap-4 p-6 lg:col-span-6">
                    @svg('heroicon-o-wallet', 'size-8 shrink-0 text-link', ['aria-hidden' => 'true'])
                    <div>
                        <h3 class="text-xl font-bold">{{ __('app.home_wallet_title') }}</h3>
                        <p class="mt-2 leading-relaxed text-muted">{{ __('app.home_wallet_text') }}</p>
                    </div>
                </article>
            @endif
        </div>
    </x-home.section>
</div>
