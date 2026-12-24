@php
    $links = array_filter([
        '#how' => __('app.nav_how'),
        '#features' => __('app.nav_features'),
        '#pricing' => $plans->isNotEmpty() ? __('app.nav_pricing') : null,
        '#questions' => __('app.nav_questions'),
    ]);
@endphp

<header class="sticky top-0 z-30 border-b border-line bg-canvas/95 backdrop-blur-sm">
    <div class="mx-auto flex h-16 max-w-6xl items-center justify-between gap-3 px-4 sm:h-18 sm:px-6">
        <a href="{{ route('home') }}" class="inline-flex min-h-11 items-center rounded-control" aria-label="T3al"><x-brand-lockup /></a>

        <nav class="hidden items-center md:flex" aria-label="{{ __('app.main_menu') }}">
            @foreach ($links as $target => $label)
                <a href="{{ $target }}" class="inline-flex min-h-11 items-center rounded-control px-2.5 text-sm font-medium whitespace-nowrap text-muted hover:bg-tint hover:text-tint-ink lg:px-4">{{ $label }}</a>
            @endforeach
        </nav>

        <div class="hidden items-center gap-1 md:flex">
            <x-locale-switch />
            @if ($loginUrl)
                <a href="{{ $loginUrl }}" class="inline-flex min-h-11 items-center rounded-control px-2.5 text-sm font-medium whitespace-nowrap text-muted hover:bg-tint hover:text-tint-ink lg:px-4">{{ __('app.nav_login') }}</a>
            @endif
            <a href="{{ $startUrl }}" class="btn btn-primary ms-2 min-h-11 text-sm whitespace-nowrap max-lg:px-4">{{ $loginUrl ? __('app.nav_start') : __('app.nav_dashboard') }}</a>
        </div>

        <div class="flex items-center gap-2 md:hidden">
            <a href="{{ $startUrl }}" class="btn btn-primary min-h-11 px-4 text-sm">{{ $loginUrl ? __('app.nav_start') : __('app.nav_dashboard') }}</a>
            <details class="group" data-menu>
                <summary class="flex size-11 cursor-pointer list-none items-center justify-center rounded-control border border-line-strong bg-surface [&::-webkit-details-marker]:hidden" aria-label="{{ __('app.main_menu') }}">
                    @svg('heroicon-o-bars-3', 'size-6 group-open:hidden', ['aria-hidden' => 'true'])
                    @svg('heroicon-o-x-mark', 'hidden size-6 group-open:block', ['aria-hidden' => 'true'])
                </summary>
                <nav class="absolute inset-x-0 top-full border-b border-line bg-surface px-4 py-3 shadow-lift" aria-label="{{ __('app.main_menu') }}">
                    @foreach ($links as $target => $label)
                        <a href="{{ $target }}" class="flex min-h-12 items-center rounded-control px-3 font-medium hover:bg-tint">{{ $label }}</a>
                    @endforeach
                    <div class="mt-2 flex items-center justify-between border-t border-line pt-2">
                        @if ($loginUrl)
                            <a href="{{ $loginUrl }}" class="flex min-h-12 items-center rounded-control px-3 font-medium hover:bg-tint">{{ __('app.nav_login') }}</a>
                        @endif
                        <x-locale-switch class="min-h-12 text-base" />
                    </div>
                </nav>
            </details>
        </div>
    </div>
</header>
