@props(['title', 'shop' => null, 'width' => 'max-w-md'])

{{-- Pages reached from a link: a customer's card, a team invitation, the privacy page. --}}
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" dir="{{ app()->getLocale() === 'ar' ? 'rtl' : 'ltr' }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <title>{{ $title }}</title>
        <x-head-icons :dark="false" />
        {{ $head ?? '' }}
        @vite(['resources/css/app.css'])
    </head>
    <body class="flex min-h-dvh flex-col antialiased">
        <a href="#main" class="skip-link">{{ __('app.skip_to_content') }}</a>

        <header class="mx-auto flex h-16 w-full items-center justify-between gap-3 px-4 sm:px-6 {{ $width }}">
            @if ($shop)
                <span class="flex min-w-0 items-center gap-3">
                    <x-ui.avatar :name="$shop->name" :image="$shop->logoUrl()" />
                    <bdi class="name font-semibold">{{ $shop->name }}</bdi>
                </span>
            @else
                <a href="{{ route('home') }}" class="inline-flex min-h-11 items-center rounded-control"><x-brand-lockup /></a>
            @endif
            <x-locale-switch class="-me-3 shrink-0" />
        </header>

        <main id="main" class="mx-auto w-full flex-1 px-4 pt-2 pb-10 sm:px-6 sm:pt-4 {{ $width }}">
            {{ $slot }}
        </main>

        <footer class="mx-auto flex w-full flex-wrap items-center justify-between gap-x-4 px-4 pb-6 text-sm text-muted sm:px-6 {{ $width }}">
            <a href="{{ route('home') }}" class="inline-flex min-h-11 items-center gap-2 rounded-control hover:text-ink">
                <x-brand-mark class="size-6" />
                {{ __('app.made_with_t3al') }}
            </a>
            <a href="{{ route('privacy') }}" class="inline-flex min-h-11 items-center rounded-control hover:text-ink">{{ __('app.privacy') }}</a>
        </footer>
    </body>
</html>
