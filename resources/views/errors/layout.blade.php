@php
    /*
     * Everything this page needs is inside it. An error can happen before the styles, the
     * database or the session are available, and the page must still open. That is also why
     * the language is chosen here, before any text is read.
     */
    app()->setLocale(\App\Http\Middleware\SetLocale::choice(request()));

    $title = __("app.error_{$error}_title");
    $text = __("app.error_{$error}_text");
    $code = $exception->getStatusCode();
    $isArabic = app()->getLocale() === 'ar';
    $retry ??= false;
@endphp
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" dir="{{ $isArabic ? 'rtl' : 'ltr' }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="robots" content="noindex">
        <meta name="color-scheme" content="light">
        <title>{{ $title }} · T3al</title>
        <link rel="icon" href="{{ \App\Support\Brand::picture('favicon.svg') }}" type="image/svg+xml">
        <style>
            * { box-sizing: border-box; margin: 0; }
            body { display: flex; min-height: 100vh; min-height: 100dvh; align-items: center; justify-content: center; padding: 1.5rem; background: #F3F8F5; color: #12261D; font-family: 'Readex Pro', ui-sans-serif, system-ui, -apple-system, 'Segoe UI', Tahoma, sans-serif; line-height: 1.6; -webkit-font-smoothing: antialiased; }
            main { width: 100%; max-width: 27rem; padding: 2.5rem 1.75rem; border: 1px solid #DDE9E2; border-radius: 1.75rem; background: #FFFFFF; text-align: center; }
            .stamps { display: flex; justify-content: center; gap: .625rem; }
            .stamps svg { width: 3.25rem; height: 3.25rem; --mark: #BEE9D1; --mark-ink: #16553D; --mark-dots: #16553D; }
            .stamps .missed { border: 2px dashed #8CA397; border-radius: 50%; transform: rotate(-16deg); --mark: transparent; --mark-ink: #8CA397; --mark-dots: #8CA397; }
            h1 { margin-top: 1.5rem; font-size: 1.5rem; line-height: 1.35; }
            p { margin-top: .5rem; color: #4F6459; }
            .actions { display: flex; flex-wrap: wrap; justify-content: center; gap: .75rem; margin-top: 1.75rem; }
            a, button { display: inline-flex; min-height: 3rem; align-items: center; border: 1px solid transparent; border-radius: .875rem; padding: .5rem 1.5rem; background: #1F855B; color: #FFFFFF; font: inherit; font-weight: 600; text-decoration: none; cursor: pointer; }
            a:hover, button:hover { background: #196B4A; }
            .second { border-color: #C2D3CA; background: #FFFFFF; color: #12261D; }
            .second:hover { background: #F7FBF9; }
            :focus-visible { outline: 3px solid #38A475; outline-offset: 3px; }
            small { display: block; margin-top: 1.75rem; color: #4F6459; }
        </style>
    </head>
    <body>
        <main>
            {{-- Two stamps collected and one that did not make it. --}}
            <div class="stamps" aria-hidden="true">
                <x-brand-mark round />
                <x-brand-mark round />
                <x-brand-mark round class="missed" />
            </div>
            <h1>{{ $title }}</h1>
            <p>{{ $text }}</p>
            <div class="actions">
                @if ($retry)
                    {{-- An expired form is opened again, because sending it a second time would fail the same way. --}}
                    <button type="button" onclick="{{ $error === '419' ? "location.replace(document.referrer || '/')" : 'location.reload()' }}">{{ __('app.try_again') }}</button>
                @endif
                <a href="{{ url('/') }}" @class(['second' => $retry])>{{ __('app.back_to_home') }}</a>
            </div>
            <small>{{ __('app.error_code', ['code' => $code]) }}</small>
        </main>
    </body>
</html>
