@php
    $isArabic = app()->getLocale() === 'ar';
    $side = $isArabic ? 'right' : 'left';
    $font = "'Readex Pro', -apple-system, 'Segoe UI', Tahoma, Arial, sans-serif";
@endphp
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" dir="{{ $isArabic ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="color-scheme" content="light">
    <title>{{ $heading }}</title>
</head>
<body style="margin:0;padding:0;background-color:#F3F8F5;color:#12261D;font-family:{{ $font }};">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background-color:#F3F8F5;">
    <tr>
        <td align="center" style="padding:32px 16px;">
            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" dir="{{ $isArabic ? 'rtl' : 'ltr' }}" style="max-width:560px;">
                <tr>
                    <td align="{{ $side }}" style="padding:0 8px 20px;">
                        <img src="{{ asset('icons/icon-192.png') }}" width="44" height="44" alt="T3al" style="display:block;border:0;border-radius:12px;font-size:18px;font-weight:700;color:#1F855B;">
                    </td>
                </tr>
                <tr>
                    <td align="{{ $side }}" style="background-color:#FFFFFF;border:1px solid #DDE9E2;border-radius:20px;padding:32px 28px;font-family:{{ $font }};">
                        <h1 style="margin:0 0 14px;font-size:22px;line-height:1.4;font-weight:700;color:#12261D;">{{ $heading }}</h1>
                        @foreach ($lines as $line)
                            <p style="margin:0 0 14px;font-size:16px;line-height:1.75;color:#3B4D44;">{{ $line }}</p>
                        @endforeach
                        @if ($action)
                            <table role="presentation" cellpadding="0" cellspacing="0" border="0" style="margin:22px 0 20px;">
                                <tr>
                                    <td align="center" style="background-color:#1F855B;border-radius:14px;">
                                        <a href="{{ $action['url'] }}" style="display:inline-block;padding:14px 30px;font-family:{{ $font }};font-size:16px;font-weight:600;color:#FFFFFF;text-decoration:none;">{{ $action['label'] }}</a>
                                    </td>
                                </tr>
                            </table>
                        @endif
                        @if ($footnote)
                            <p style="margin:0;font-size:14px;line-height:1.7;color:#4F6459;">{{ $footnote }}</p>
                        @endif
                        @if ($action)
                            <p style="margin:18px 0 0;padding-top:18px;border-top:1px solid #DDE9E2;font-size:13px;line-height:1.7;color:#4F6459;">
                                {{ __('app.mail_link_help') }}<br>
                                <a href="{{ $action['url'] }}" dir="ltr" style="color:#196B4A;word-break:break-all;">{{ $action['url'] }}</a>
                            </p>
                        @endif
                    </td>
                </tr>
                <tr>
                    <td align="{{ $side }}" style="padding:20px 8px 0;font-family:{{ $font }};font-size:13px;line-height:1.7;color:#4F6459;">
                        T3al · {{ __('app.mail_footer') }}
                    </td>
                </tr>
            </table>
        </td>
    </tr>
</table>
</body>
</html>
