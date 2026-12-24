@props(['dark' => true])

{{-- The fonts start loading with the stylesheet, so the text does not move when they arrive. --}}
@foreach (app()->getLocale() === 'ar' ? ['arabic', 'latin'] : ['latin'] as $script)
    <link rel="preload" href="{{ Vite::asset("resources/fonts/readex-pro-{$script}.woff2") }}" as="font" type="font/woff2" crossorigin>
@endforeach
<link rel="icon" href="{{ asset('favicon.ico') }}" sizes="32x32">
<link rel="icon" href="{{ asset('favicon.svg') }}" type="image/svg+xml">
<link rel="apple-touch-icon" href="{{ asset('icons/apple-touch-icon.png') }}">
@if ($dark)
    <meta name="theme-color" content="#F3F8F5" media="(prefers-color-scheme: light)">
    <meta name="theme-color" content="#0B1712" media="(prefers-color-scheme: dark)">
@else
    <meta name="theme-color" content="#F3F8F5">
    <meta name="color-scheme" content="light">
@endif
