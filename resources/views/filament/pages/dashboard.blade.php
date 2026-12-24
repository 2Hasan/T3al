@php
    use App\Filament\Pages\ActivityLog;
    use App\Filament\Pages\Analytics;
    use App\Filament\Pages\ScanCard;
    use App\Filament\Resources\LoyaltyPrograms\LoyaltyProgramResource;
    use App\Filament\Resources\Orders\OrderResource;

    $canScan = ScanCard::canAccess();
    $canOrder = OrderResource::canAccess();
    $isSettingUp = $steps !== [];
@endphp

<x-filament-panels::page>
    {{-- Greeting and the main action --}}
    <section class="relative isolate overflow-hidden rounded-panel bg-mint-200 p-6 text-mint-950 sm:p-8 dark:bg-mint-900 dark:text-mint-50">
        <span class="pointer-events-none absolute -end-16 -top-28 -z-10 size-72 rounded-full bg-mint-300/50 dark:bg-mint-800" aria-hidden="true"></span>
        <div class="flex flex-col gap-6 xl:flex-row xl:items-center xl:justify-between">
            <div class="min-w-0">
                <p class="text-sm">{{ $today }}</p>
                <h1 class="mt-1 text-2xl leading-snug font-bold break-words sm:text-3xl">{{ $greeting }}</h1>
                <p class="mt-1 text-sm sm:text-base">{{ __(match (true) {
                    ! $shop->isOperational() => 'app.dashboard_stopped_line',
                    $isNew => 'app.dashboard_new_line',
                    $isOwner => 'app.dashboard_owner_line',
                    default => 'app.dashboard_staff_line',
                }, ['shop' => $shop->name]) }}</p>
            </div>

            @if ($canScan || $canOrder)
                <div class="grid shrink-0 grid-cols-2 gap-3 sm:flex">
                    @if ($canScan)
                        <a href="{{ ScanCard::getUrl() }}" class="btn btn-lg col-span-2 bg-mint-800 text-white hover:bg-mint-900 dark:bg-mint-300 dark:text-mint-950 dark:hover:bg-mint-200">
                            @svg('heroicon-o-qr-code', 'size-6', ['aria-hidden' => 'true'])
                            {{ __('app.scan_card') }}
                        </a>
                        <a href="{{ ScanCard::getUrl(['action' => 'registerCustomer']) }}" class="btn btn-lg bg-white px-4 text-mint-950 hover:bg-mint-50 max-sm:flex-col max-sm:gap-1 max-sm:px-2 max-sm:text-sm dark:bg-white/10 dark:text-white dark:hover:bg-white/20 {{ $canOrder ? '' : 'col-span-2' }}">
                            @svg('heroicon-o-user-plus', 'size-5', ['aria-hidden' => 'true'])
                            {{ __('app.new_customer') }}
                        </a>
                    @endif
                    @if ($canOrder)
                        {{-- The main button in a shop that only uses orders. --}}
                        <a href="{{ OrderResource::getUrl() }}" @class([
                            'btn btn-lg',
                            'bg-white px-4 text-mint-950 hover:bg-mint-50 max-sm:flex-col max-sm:gap-1 max-sm:px-2 max-sm:text-sm dark:bg-white/10 dark:text-white dark:hover:bg-white/20' => $canScan,
                            'col-span-2 bg-mint-800 text-white hover:bg-mint-900 dark:bg-mint-300 dark:text-mint-950 dark:hover:bg-mint-200' => ! $canScan,
                        ])>
                            @svg('heroicon-o-clipboard-document-list', $canScan ? 'size-5' : 'size-6', ['aria-hidden' => 'true'])
                            {{ __('app.orders') }}
                        </a>
                    @endif
                </div>
            @endif
        </div>
    </section>

    @if ($isNew)
        {{-- The first days: what to do next, beside the card customers will get. --}}
        <div class="grid items-start gap-5 md:grid-cols-2 wide:grid-cols-3">
            @include('filament.partials.first-steps', ['class' => $program ? 'wide:col-span-2' : 'col-span-full', 'canHide' => false])

            @if ($program)
                <x-ui.card :title="__('app.your_card')" :description="__('app.your_card_text')">
                    <x-loyalty-card
                        :shop="$shop->name"
                        :logo="$shop->logoUrl()"
                        :program="$program->name"
                        :reward="$program->reward_label"
                        :required="$program->stamps_required"
                        :stamps="(int) max(1, round($program->stamps_required * 0.4))"
                        :background="$program->background_color"
                        :foreground="$program->foreground_color"
                        :label="$program->label_color"
                        :icon="$program->stamp_icon"
                    />
                    <a href="{{ LoyaltyProgramResource::getUrl('edit', ['record' => $program]) }}" class="btn btn-soft mt-5 w-full">
                        @svg('heroicon-o-paint-brush', 'size-5', ['aria-hidden' => 'true'])
                        {{ __('app.edit_design') }}
                    </a>
                </x-ui.card>
            @endif
        </div>
    @elseif ($isOwner)
        @if ($shop->isOperational() && $figures !== [])
            <div class="grid grid-cols-2 gap-3 sm:gap-4 xl:grid-cols-4">
                @foreach ($figures as $figure)
                    <x-ui.stat :label="$figure['label']" :value="$figure['value']" :hint="$figure['hint']" :icon="$figure['icon']" :tone="$figure['tone']" :href="$figure['href']" />
                @endforeach
            </div>
        @endif

        @if ($attention !== [])
            <section aria-labelledby="attention-title">
                <h2 id="attention-title" class="sr-only">{{ __('app.needs_attention') }}</h2>
                <ul class="grid gap-3 sm:gap-4 wide:auto-cols-fr wide:grid-flow-col">
                    @foreach ($attention as $item)
                        <li class="min-w-0">
                            <a href="{{ $item['url'] }}" class="card flex h-full items-center gap-3 px-4 py-3 transition-colors hover:border-line-strong sm:px-5">
                                <span @class([
                                    'flex size-9 shrink-0 items-center justify-center rounded-xl',
                                    'bg-tint text-tint-ink' => $item['tone'] === 'good',
                                    'bg-warn text-warn-ink' => $item['tone'] === 'warn',
                                    'bg-info text-info-ink' => $item['tone'] === 'info',
                                ]) aria-hidden="true">@svg($item['icon'], 'size-5')</span>
                                <span class="min-w-0 flex-1 text-sm leading-relaxed font-medium text-ink">{{ $item['text'] }}</span>
                                @svg('heroicon-m-chevron-right', 'size-5 shrink-0 text-muted rtl:rotate-180', ['aria-hidden' => 'true'])
                            </a>
                        </li>
                    @endforeach
                </ul>
            </section>
        @endif

        {{-- The first steps stand beside the chart until they are done. After that the latest operations take their place. --}}
        @php($hasOperations = $recent?->isNotEmpty() ?? false)
        <div @class(['grid gap-5 wide:grid-cols-3', 'items-start wide:grid-rows-[auto_1fr]' => $isSettingUp])>
            @if ($isSettingUp)
                @include('filament.partials.first-steps', ['class' => $week || $hasOperations ? 'wide:order-2 wide:row-span-2' : 'wide:col-span-3', 'canHide' => $shop->isOperational()])
            @endif

            @if ($week)
                <x-ui.card :title="$week['title']" @class(['wide:order-1', 'wide:col-span-2' => $isSettingUp || $hasOperations, 'wide:col-span-3' => ! $isSettingUp && ! $hasOperations])>
                    @if ($week['isStamps'] && Analytics::canAccess())
                        <x-slot:actions>
                            <a href="{{ Analytics::getUrl() }}" class="inline-flex min-h-11 items-center text-sm font-semibold text-link hover:underline">{{ __('app.all_analytics') }}</a>
                        </x-slot:actions>
                    @endif

                    <p class="flex flex-wrap items-baseline gap-x-3 gap-y-1">
                        <span class="text-3xl font-bold text-ink">{{ number_format($week['total']) }}</span>
                        <x-ui.change :now="$week['total']" :before="$week['previous']" :period="__('app.the_week_before')" />
                    </p>
                    <x-ui.columns class="mt-6" :rows="$week['rows']" :label="$week['title']" :unit="$week['unit']" :column="__('app.day')" />
                </x-ui.card>
            @endif

            @if ($hasOperations)
                <x-ui.card :title="__('app.latest_operations')" @class(['wide:order-3', 'wide:col-span-2' => $isSettingUp, 'wide:col-span-3' => ! $isSettingUp && ! $week])>
                    @if (ActivityLog::canAccess())
                        <x-slot:actions>
                            <a href="{{ ActivityLog::getUrl() }}" class="inline-flex min-h-11 items-center text-sm font-semibold text-link hover:underline">{{ __('app.view_all') }}</a>
                        </x-slot:actions>
                    @endif

                    @include('filament.partials.activity-list', ['activities' => $recent, 'showCustomer' => true, 'showStaff' => true])
                </x-ui.card>
            @endif
        </div>
    @else
        @if ($figures !== [])
            <div @class(['grid grid-cols-2 gap-3 sm:gap-4', 'sm:grid-cols-3' => count($figures) === 3])>
                @foreach ($figures as $figure)
                    <x-ui.stat :label="$figure['label']" :value="$figure['value']" :hint="$figure['hint']" :icon="$figure['icon']" :tone="$figure['tone']" :href="$figure['href']" @class(['last:odd:col-span-2', 'sm:last:odd:col-span-1' => count($figures) === 3]) />
                @endforeach
            </div>
        @endif

        @if ($recent !== null)
            <x-ui.card :title="__('app.my_latest_operations')">
                @if ($recent->isEmpty())
                    <x-ui.empty icon="heroicon-o-clock" :title="__('app.no_own_activity')" :text="__('app.no_own_activity_help')" class="py-6">
                        @if ($canScan)
                            <a href="{{ ScanCard::getUrl() }}" class="btn btn-soft">{{ __('app.scan_card') }}</a>
                        @endif
                    </x-ui.empty>
                @else
                    @include('filament.partials.activity-list', ['activities' => $recent, 'showCustomer' => true])
                @endif
            </x-ui.card>
        @endif
    @endif
</x-filament-panels::page>
