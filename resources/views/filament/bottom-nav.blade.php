@php
    $navigation = \App\Support\BottomNavigation::build();
    $items = $navigation['items'];
    $scan = $navigation['scan'];

    // Two places on each side of the scan button. The menu button takes the last one.
    $before = $scan ? array_slice($items, 0, 2) : $items;
    $after = $scan ? array_slice($items, 2) : [];
    $columns = count($before) + count($after) + ($scan ? 1 : 0) + 1;
@endphp

<nav aria-label="{{ __('app.main_menu') }}"
     class="fixed inset-x-0 bottom-0 z-20 border-t border-line bg-surface pb-[env(safe-area-inset-bottom)] lg:hidden">
    <ul class="mx-auto grid max-w-lg items-stretch px-1" style="grid-template-columns: repeat({{ $columns }}, minmax(0, 1fr));">
        @foreach ($before as $item)
            @include('filament.bottom-nav-item', ['item' => $item])
        @endforeach

        @if ($scan)
            <li class="flex justify-center">
                <a href="{{ $scan['url'] }}" @if ($scan['active']) aria-current="page" @endif
                   class="flex min-h-16 w-full flex-col items-center justify-end gap-0.5 pb-1.5 text-xs font-semibold text-link">
                    <span class="-mt-6 flex size-14 items-center justify-center rounded-2xl bg-accent text-accent-ink shadow-lift ring-4 ring-surface" aria-hidden="true">
                        @svg('heroicon-o-qr-code', 'size-7')
                    </span>
                    <span class="max-w-full truncate px-1 leading-5 max-[22rem]:px-0 max-[22rem]:text-[0.6875rem]">{{ $scan['label'] }}</span>
                </a>
            </li>
        @endif

        @foreach ($after as $item)
            @include('filament.bottom-nav-item', ['item' => $item])
        @endforeach

        <li class="flex justify-center">
            <button type="button" x-data x-on:click="$store.sidebar.open($event.currentTarget)" aria-controls="fi-main-sidebar" x-bind:aria-expanded="$store.sidebar.isOpen"
                    class="flex min-h-16 w-full cursor-pointer flex-col items-center justify-end gap-0.5 pb-1.5 text-xs font-medium text-muted">
                <span class="flex h-8 w-14 items-center justify-center" aria-hidden="true">@svg('heroicon-o-bars-3', 'size-6')</span>
                <span class="max-w-full truncate px-1 leading-5 max-[22rem]:px-0 max-[22rem]:text-[0.6875rem]">{{ __('app.more') }}</span>
            </button>
        </li>
    </ul>
</nav>
