@php
    use App\Filament\Resources\LoyaltyPrograms\LoyaltyProgramResource;

    $shop = filament()->getTenant();
    [$current, $earlier] = $this->programs->partition('is_active');
    $rewardLine = fn ($program): string => __('app.reward_after', [
        'reward' => $program->reward_label,
        'stamps' => trans_choice('app.stamps_count', $program->stamps_required, ['count' => $program->stamps_required]),
    ]);
@endphp

<x-filament-panels::page>
    @if ($this->programs->isEmpty())
        <x-ui.card>
            <x-ui.empty icon="heroicon-o-credit-card" :title="__('app.no_cards')" :text="__('app.no_cards_help')">
                <a href="{{ LoyaltyProgramResource::getUrl('create') }}" class="btn btn-primary">{{ __('app.new_card') }}</a>
            </x-ui.empty>
        </x-ui.card>
    @endif

    @foreach ($current as $program)
        <section wire:key="card-{{ $program->id }}" class="card grid gap-6 p-5 sm:p-6 md:grid-cols-2 md:items-center md:gap-8 wide:grid-cols-[minmax(0,24rem)_minmax(0,1fr)] xl:gap-10 xl:p-8">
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

            <div class="min-w-0">
                <x-ui.pill tone="good" icon="heroicon-m-check-circle">{{ __('app.current_card') }}</x-ui.pill>
                <h2 class="mt-3 text-xl font-bold break-words text-ink sm:text-2xl">{{ $program->name }}</h2>
                <p class="mt-1 text-muted">{{ $rewardLine($program) }}</p>

                <dl class="mt-6 grid grid-cols-3 divide-x divide-line rounded-control border border-line bg-soft">
                    @foreach ([
                        [__('app.customers'), $program->loyalty_cards_count],
                        [__('app.lifetime_stamps'), $program->loyalty_cards_sum_lifetime_stamps],
                        [__('app.rewards_redeemed'), $program->loyalty_cards_sum_rewards_redeemed],
                    ] as [$label, $value])
                        <div class="flex min-w-0 flex-col-reverse justify-end px-2 py-4 text-center xl:px-5">
                            <dt class="mt-1 text-xs leading-snug text-muted sm:text-sm">{{ $label }}</dt>
                            <dd class="text-xl font-bold text-ink tabular-nums sm:text-2xl">{{ number_format((int) $value) }}</dd>
                        </div>
                    @endforeach
                </dl>

                @if (filled($program->terms))
                    <p class="mt-5 text-sm leading-relaxed text-muted"><span class="font-medium text-ink">{{ __('app.card_terms_section') }}:</span> <bdi>{{ $program->terms }}</bdi></p>
                @endif

                <a href="{{ LoyaltyProgramResource::getUrl('edit', ['record' => $program]) }}" class="btn btn-soft mt-6 w-full sm:w-auto">
                    @svg('heroicon-o-paint-brush', 'size-5', ['aria-hidden' => 'true'])
                    {{ __('app.edit_design') }}
                </a>
            </div>
        </section>
    @endforeach

    @if ($earlier->isNotEmpty())
        <x-ui.card :title="__('app.other_cards')" :description="__('app.other_cards_help')" flush>
            <ul class="mt-3">
                @foreach ($earlier as $program)
                    <li wire:key="card-{{ $program->id }}" class="flex flex-wrap items-center gap-x-4 gap-y-3 border-t border-line px-5 py-4 sm:px-6">
                        <span class="flex size-12 shrink-0 items-center justify-center rounded-2xl" style="background-color: {{ $program->background_color }}; color: {{ $program->foreground_color }};" aria-hidden="true">
                            <x-stamp-icon :name="$program->stamp_icon" class="size-7" />
                        </span>
                        <span class="min-w-0 flex-1 basis-48">
                            <bdi class="name font-semibold text-ink">{{ $program->name }}</bdi>
                            <span class="block text-sm text-muted">{{ $rewardLine($program) }} · {{ trans_choice('app.customers_count', $program->loyalty_cards_count, ['count' => number_format($program->loyalty_cards_count)]) }}</span>
                        </span>
                        <span class="flex shrink-0 flex-wrap items-center gap-2">
                            <button type="button" wire:click="mountAction('makeCurrent', { program: {{ $program->id }} })" class="btn btn-line min-h-11 px-4 text-sm">{{ __('app.make_current_card') }}</button>
                            <a href="{{ LoyaltyProgramResource::getUrl('edit', ['record' => $program]) }}" class="btn btn-quiet min-h-11 px-3 text-sm">{{ __('app.edit') }}</a>
                        </span>
                    </li>
                @endforeach
            </ul>
        </x-ui.card>
    @endif
</x-filament-panels::page>
