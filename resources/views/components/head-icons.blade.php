@props(['dark' => true])

{{-- The fonts start loading with the stylesheet, so the text does not move when they arrive.
     This only saves time: a build that does not list them must not stop the page. --}}
@foreach (app()->getLocale() === 'ar' ? ['arabic', 'latin'] : ['latin'] as $script)
    @if ($font = rescue(fn () => Vite::asset("resources/fonts/readex-pro-{$script}.woff2"), report: false))
        <link rel="preload" href="{{ $font }}" as="font" type="font/woff2" crossorigin>
    @endif
@endforeach
<link rel="icon" href="{{ \App\Support\Brand::picture('favicon.ico') }}" sizes="32x32">
<link rel="icon" href="{{ \App\Support\Brand::picture('favicon.svg') }}" type="image/svg+xml">
<link rel="apple-touch-icon" href="{{ \App\Support\Brand::picture('icons/apple-touch-icon.png') }}">
@if ($dark)
    <meta name="theme-color" content="#F3F8F5" media="(prefers-color-scheme: light)">
    <meta name="theme-color" content="#0B1712" media="(prefers-color-scheme: dark)">
@else
    <meta name="theme-color" content="#F3F8F5">
    <meta name="color-scheme" content="light">
@endif
