@php
    use App\Filament\Resources\LoyaltyCards\LoyaltyCardResource;
    use App\Support\Birthday;

    $card = $this->card();
    $customer = $card->customer;
    $program = $card->loyaltyProgram;
    $hasOffers = $card->merchant->hasFeature('smart_offers');
    $visits = $card->activities()->counted()->where('type', \App\Enums\CardActivityType::Stamp)->count();
@endphp

<x-filament-panels::page>
    <div class="grid items-start gap-5 md:grid-cols-2 wide:grid-cols-5">
        <div class="min-w-0 space-y-5 wide:col-span-2">
            <x-loyalty-card
                :shop="$card->merchant->name"
                :logo="$card->merchant->logoUrl()"
                :program="$program->name"
                :reward="$program->reward_label"
                :required="$program->stamps_required"
                :stamps="$card->stamps"
                :rewards="$card->rewards_available"
                :background="$program->background_color"
                :foreground="$program->foreground_color"
                :label="$program->label_color"
                :icon="$program->stamp_icon"
            />

            <section class="card px-5 sm:px-6" aria-label="{{ __('app.customer_details') }}">
                <dl class="divide-y divide-line">
                    <div class="flex items-center justify-between gap-4 py-4">
                        <dt class="text-sm text-muted">{{ __('app.phone_number') }}</dt>
                        <dd class="font-medium text-ink">{{ LoyaltyCardResource::phoneHtml($customer->phone) }}</dd>
                    </div>
                    @if ($hasOffers)
                        <div class="flex items-center justify-between gap-4 py-4">
                            <dt class="text-sm text-muted">{{ __('app.birthday') }}</dt>
                            <dd class="font-medium text-ink">{{ Birthday::label($customer->birthday) ?? __('app.not_added') }}</dd>
                        </div>
                    @endif
                    <div class="flex items-center justify-between gap-4 py-4">
                        <dt class="text-sm text-muted">{{ __('app.joined') }}</dt>
                        <dd class="font-medium text-ink">{{ $card->created_at->locale(app()->getLocale())->isoFormat('D MMMM YYYY') }}</dd>
                    </div>
                    <div class="flex items-center justify-between gap-4 py-2">
                        <dt class="text-sm text-muted">{{ __('app.card_page') }}</dt>
                        <dd><a href="{{ route('cards.show', $card) }}" target="_blank" rel="noopener" class="inline-flex min-h-11 items-center gap-1.5 font-medium text-link hover:underline">{{ __('app.open_link') }} @svg('heroicon-m-arrow-top-right-on-square', 'size-4', ['aria-hidden' => 'true'])</a></dd>
                    </div>
                </dl>
            </section>
        </div>

        <div class="min-w-0 space-y-5 wide:col-span-3">
            <dl class="grid grid-cols-2 gap-3 sm:max-md:grid-cols-4 wide:grid-cols-4">
                @foreach ([
                    [__('app.visits'), number_format($visits)],
                    [__('app.lifetime_stamps'), number_format($card->lifetime_stamps)],
                    [__('app.rewards_available'), number_format($card->rewards_available)],
                    [__('app.rewards_redeemed'), number_format($card->rewards_redeemed)],
                ] as [$label, $value])
                    <div class="card flex flex-col justify-between gap-2 p-4">
                        <dt class="text-sm text-muted">{{ $label }}</dt>
                        <dd class="text-2xl font-bold text-ink">{{ $value }}</dd>
                    </div>
                @endforeach
            </dl>

            <x-ui.card :title="__('app.card_history')">
                @if ($this->history->isEmpty())
                    <x-ui.empty icon="heroicon-o-clock" :title="__('app.no_activity')" :text="__('app.no_card_activity_help')" class="py-6" />
                @else
                    @include('filament.partials.activity-list', ['activities' => $this->history, 'showStaff' => true, 'undoableId' => $this->undoableId()])

                    @if ($this->hasMoreHistory)
                        <button type="button" wire:click="showMoreHistory" wire:loading.attr="disabled" wire:target="showMoreHistory" class="btn btn-line mt-4 w-full">{{ __('app.show_more') }}</button>
                    @endif
                @endif
            </x-ui.card>
        </div>
    </div>
</x-filament-panels::page>
