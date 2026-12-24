@php
    $user = filament()->auth()->user();
    $other = app()->getLocale() === 'ar' ? 'en' : 'ar';
@endphp

<header class="auth-bar flex items-center justify-between gap-3 px-5 py-4 sm:px-8">
    <a href="{{ $user ? filament()->getUrl() : route('home') }}" class="flex min-h-11 items-center text-ink">
        <x-brand-lockup />
        <span class="sr-only">{{ $user ? __('app.back_to_panel') : __('app.back_to_home') }}</span>
    </a>

    <a href="{{ route('locale.switch', $other) }}" lang="{{ $other }}" hreflang="{{ $other }}"
       class="flex min-h-11 items-center gap-2 rounded-control px-3 text-sm font-medium text-muted hover:bg-soft hover:text-ink">
        @svg('heroicon-o-language', 'size-5', ['aria-hidden' => 'true'])
        {{ $other === 'en' ? 'English' : 'العربية' }}
    </a>
</header>
