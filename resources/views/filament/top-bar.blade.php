@php
    $shop = filament()->getTenant();
    $user = filament()->auth()->user();
@endphp

{{-- Phones and tablets only. On wide screens the side menu already shows all of this. --}}
<header class="sticky top-0 z-20 border-b border-line bg-canvas/95 backdrop-blur-sm lg:hidden">
    <div class="flex h-15 items-center justify-between gap-3 px-4">
        <a href="{{ filament()->getHomeUrl() ?? filament()->getUrl() }}" class="flex min-h-11 min-w-0 items-center gap-3">
            @if ($shop)
                <x-ui.avatar :name="$shop->name" :image="$shop->logoUrl()" size="size-9" class="rounded-xl" />
                <bdi class="name font-semibold text-ink">{{ $shop->name }}</bdi>
            @else
                <x-brand-lockup :label="__('app.admin_panel')" />
            @endif
        </a>

        @if (filament()->hasProfile())
            <a href="{{ filament()->getProfileUrl() }}" class="flex size-11 shrink-0 items-center justify-center">
                <x-ui.avatar :name="$user->name" size="size-9" class="rounded-full" />
                <span class="sr-only">{{ __('app.nav_profile') }}</span>
            </a>
        @endif
    </div>
</header>
