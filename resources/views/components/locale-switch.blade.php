{{-- A link to the same page in the other language, written in that language. --}}
@php($other = app()->getLocale() === 'ar' ? 'en' : 'ar')

<a href="{{ route('locale.switch', $other) }}" lang="{{ $other }}" hreflang="{{ $other }}" rel="nofollow"
   {{ $attributes->merge(['class' => 'inline-flex min-h-11 items-center rounded-control px-3 text-sm font-medium text-muted hover:bg-tint hover:text-tint-ink']) }}>{{ $other === 'ar' ? 'العربية' : 'English' }}</a>
