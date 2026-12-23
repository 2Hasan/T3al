@php
    use App\Enums\CardActivityType;
@endphp

@if ($offers->isNotEmpty())
    <x-ui.card :title="__('app.offers_for_you')">
        <ul class="space-y-4">
            @foreach ($offers as $offer)
                <li class="flex items-start gap-3">
                    <span class="flex size-10 shrink-0 items-center justify-center rounded-2xl bg-tint text-tint-ink" aria-hidden="true">@svg('heroicon-o-sparkles', 'size-5')</span>
                    <p class="min-w-0">
                        <span class="block font-medium">{{ $offer->name }}</span>
                        <span class="block text-sm leading-relaxed text-muted">{{ $offer->summary() }}</span>
                    </p>
                </li>
            @endforeach
        </ul>
    </x-ui.card>
@endif

<x-ui.card :title="__('app.your_visits')">
    @if ($activities->isEmpty())
        <p class="text-sm leading-relaxed text-muted">{{ __('app.your_visits_empty') }}</p>
    @else
        <ul class="divide-y divide-line">
            @foreach ($activities as $activity)
                @php($isStamp = $activity->type === CardActivityType::Stamp)
                <li class="flex items-center gap-3 py-3 first:pt-0 last:pb-0">
                    <span @class([
                        'flex size-10 shrink-0 items-center justify-center rounded-2xl',
                        'bg-tint text-tint-ink' => $isStamp,
                        'bg-warn text-warn-ink' => ! $isStamp,
                    ]) aria-hidden="true">@svg($isStamp ? 'heroicon-o-check-badge' : 'heroicon-o-gift', 'size-5')</span>
                    <p class="min-w-0 flex-1">
                        <span class="block font-medium">{{ $isStamp ? $activity->summary() : __('app.reward_collected') }}</span>
                        @if ($activity->bonus > 0)
                            <span class="block text-sm text-muted">{{ __('app.includes_bonus', ['stamps' => trans_choice('app.stamps_count', $activity->bonus, ['count' => $activity->bonus])]) }}</span>
                        @endif
                    </p>
                    <time class="shrink-0 text-sm text-muted" datetime="{{ $activity->created_at->toIso8601String() }}">{{ $activity->created_at->setTimezone($shop->timezone)->locale(app()->getLocale())->isoFormat('D MMM') }}</time>
                </li>
            @endforeach
        </ul>
    @endif
</x-ui.card>
