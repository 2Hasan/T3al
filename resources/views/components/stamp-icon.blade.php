@props(['name' => 'smile'])

{{-- The picture inside each stamp. Keys come from App\Support\StampIcon. --}}
@switch($name)
    @case('coffee')
        <svg {{ $attributes->merge(['class' => 'size-5']) }} viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
            <path d="M4 10h12.5v4.5a5 5 0 0 1-5 5H9a5 5 0 0 1-5-5z" fill="currentColor" />
            <path d="M16.5 11.5h1a2.6 2.6 0 0 1 0 5.2h-1M8 3.5v2.8M12.5 3.5v2.8" />
        </svg>
        @break
    @case('burger')
        <svg {{ $attributes->merge(['class' => 'size-5']) }} viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">
            <path d="M3.5 10.2C3.5 6.7 7.3 4.5 12 4.5s8.5 2.2 8.5 5.7z" />
            <rect x="3" y="11.7" width="18" height="2.6" rx="1.3" />
            <path d="M3.8 15.9h16.4v.6a3 3 0 0 1-3 3H6.8a3 3 0 0 1-3-3z" />
        </svg>
        @break
    @case('check')
        <svg {{ $attributes->merge(['class' => 'size-5']) }} viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
            <path d="m5 12.5 4.5 4.5L19 7.5" />
        </svg>
        @break
    @case('cake')
    @case('scissors')
    @case('heart')
    @case('star')
    @case('bolt')
        @svg('heroicon-s-'.$name, $attributes->get('class', 'size-5'), ['aria-hidden' => 'true'])
        @break
    @default
        <svg {{ $attributes->merge(['class' => 'size-5']) }} viewBox="0 0 24 24" fill="none" aria-hidden="true">
            <circle cx="8.7" cy="8.2" r="1.7" fill="currentColor" />
            <circle cx="15.3" cy="8.2" r="1.7" fill="currentColor" />
            <path d="M5 12.3c.2 3.8 2.8 5.9 7 5.9s6.8-2.1 7-5.9" stroke="currentColor" stroke-width="2.7" stroke-linecap="round" />
        </svg>
@endswitch
