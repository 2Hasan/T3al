@php
    use App\Enums\OfferType;

    $offer = $getRecord();
    $icon = match ($offer->type) {
        OfferType::Multiplier => 'heroicon-o-square-2-stack',
        OfferType::WinBack => 'heroicon-o-arrow-uturn-left',
        OfferType::Birthday => 'heroicon-o-cake',
    };
@endphp

<div class="w-full">
    <div class="flex items-center justify-between gap-3">
        <span @class([
            'flex size-12 shrink-0 items-center justify-center rounded-2xl',
            'bg-tint text-tint-ink' => $offer->is_active,
            'bg-soft text-muted' => ! $offer->is_active,
        ]) aria-hidden="true">
            @svg($icon, 'size-6')
        </span>
        <x-ui.pill :tone="$offer->is_active ? 'good' : 'neutral'">{{ $offer->is_active ? __('app.running') : __('app.paused') }}</x-ui.pill>
    </div>
    <h3 class="mt-4 font-semibold break-words text-ink">{{ $offer->name }}</h3>
    <p class="mt-1 text-sm leading-relaxed text-muted">{{ $offer->summary() }}</p>
</div>
