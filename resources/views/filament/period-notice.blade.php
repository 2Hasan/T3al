@php
    $shop = filament()->getTenant();
    $notice = $shop ? \App\Support\SubscriptionNotice::for($shop, filament()->auth()->user()) : null;
@endphp

@if ($notice)
    <div role="status" @class([
        'mt-5 flex flex-wrap items-center gap-x-4 gap-y-3 rounded-card p-4 sm:px-5',
        'bg-warn text-warn-ink' => $notice['tone'] === 'warn',
        'bg-bad text-bad-ink' => $notice['tone'] === 'bad',
    ])>
        @svg($notice['tone'] === 'bad' ? 'heroicon-o-pause-circle' : 'heroicon-o-clock', 'size-6 shrink-0', ['aria-hidden' => 'true'])
        <p class="min-w-0 flex-1 basis-60 leading-relaxed">
            <span class="block font-semibold">{{ $notice['title'] }}</span>
            <span class="block text-sm">{{ $notice['text'] }}</span>
        </p>
        @if ($notice['url'] && ! request()->routeIs(\App\Filament\Pages\Subscription::getRouteName()))
            <a href="{{ $notice['url'] }}" class="btn btn-line w-full sm:w-auto">{{ __('app.view_subscription') }}</a>
        @endif
    </div>
@endif
