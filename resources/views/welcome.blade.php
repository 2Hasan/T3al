@php
    $title = 'T3al · '.__('app.hero_title');
    $description = __('app.hero_text');
    $image = \App\Support\Brand::picture('icons/share-'.app()->getLocale().'.png');
@endphp
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" dir="{{ app()->getLocale() === 'ar' ? 'rtl' : 'ltr' }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <title>{{ $title }}</title>
        <meta name="description" content="{{ $description }}">
        <link rel="canonical" href="{{ route('home') }}">
        <meta property="og:type" content="website">
        <meta property="og:site_name" content="T3al">
        <meta property="og:title" content="{{ __('app.hero_title') }}">
        <meta property="og:description" content="{{ $description }}">
        <meta property="og:url" content="{{ route('home') }}">
        <meta property="og:image" content="{{ $image }}">
        <meta property="og:image:width" content="1200">
        <meta property="og:image:height" content="630">
        <meta property="og:locale" content="{{ app()->getLocale() === 'ar' ? 'ar_BH' : 'en_US' }}">
        <meta name="twitter:card" content="summary_large_image">
        <x-head-icons :dark="false" />
        <script>document.documentElement.classList.add('js');</script>
        @vite(['resources/css/app.css'])
    </head>
    <body class="antialiased">
        <a href="#main" class="skip-link">{{ __('app.skip_to_content') }}</a>

        @include('home.header')

        <main id="main" class="overflow-x-clip">
            @include('home.hero')
            @include('home.how')
            @include('home.features')
            @if ($plans->isNotEmpty())
                @include('home.pricing')
            @endif
            @include('home.questions')
            @include('home.reward')
        </main>

        @include('home.footer')

        <script>
            (() => {
                const parts = document.querySelectorAll('.reveal');
                const menu = document.querySelector('[data-menu]');

                menu.addEventListener('click', (event) => event.target.closest('a') && menu.removeAttribute('open'));
                document.addEventListener('keydown', (event) => event.key === 'Escape' && menu.removeAttribute('open'));

                if (! ('IntersectionObserver' in window)) {
                    parts.forEach((part) => part.classList.add('is-in'));
                    return;
                }

                const observer = new IntersectionObserver((entries) => entries.filter((entry) => entry.isIntersecting).forEach((entry) => {
                    entry.target.classList.add('is-in');
                    observer.unobserve(entry.target);
                }), { rootMargin: '0px 0px -8% 0px' });

                parts.forEach((part) => observer.observe(part));
            })();
        </script>
    </body>
</html>
