@php
    use App\Filament\Resources\LoyaltyCards\LoyaltyCardResource;
    use App\Support\ShopAnalytics;
@endphp

{{-- Good customers who stopped coming, each with a message ready to send. --}}
<x-ui.card :title="__('app.absent_customers')" :description="__('app.absent_customers_help', ['days' => ShopAnalytics::ABSENT_DAYS])" flush>
    @if ($customers->isEmpty())
        <x-ui.empty icon="heroicon-o-face-smile" :title="__('app.no_absent_customers')" :text="__('app.no_absent_customers_help')" />
    @else
        <ul class="mt-4">
            @foreach ($customers as $card)
                <li class="flex items-center gap-3 border-t border-line px-5 py-3 sm:px-6">
                    <x-ui.avatar :name="$card->customer->name" />
                    <span class="min-w-0 flex-1">
                        <bdi class="name font-medium text-ink">{{ $card->customer->name }}</bdi>
                        <span class="block text-sm text-muted">{{ __('app.last_visit') }}: {{ $card->last_visit_at->locale(app()->getLocale())->diffForHumans() }}</span>
                    </span>
                    <a href="{{ LoyaltyCardResource::whatsappUrl($card) }}" target="_blank" rel="noopener noreferrer" class="btn btn-soft min-h-11 shrink-0 px-4 text-sm">
                        {{ __('app.whatsapp') }}
                        <span class="sr-only">{{ $card->customer->name }}</span>
                    </a>
                </li>
            @endforeach
        </ul>
    @endif
</x-ui.card>
