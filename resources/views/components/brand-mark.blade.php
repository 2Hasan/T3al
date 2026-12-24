@props(['round' => false])

{{-- The T3al mark: ت, the first letter of the name. Its two dots are the points a customer collects.
     `round` draws it as a stamp, where it stands for one on a loyalty card. --}}
<svg {{ $attributes->merge(['class' => 'shrink-0']) }} viewBox="0 0 96 96" aria-hidden="true">
    @if ($round)
        <circle cx="48" cy="48" r="48" fill="var(--mark, #1F855B)" />
    @else
        <rect width="96" height="96" rx="22" fill="var(--mark, #1F855B)" />
    @endif
    <g @if ($round) transform="translate(2.88 2.88) scale(.94)" @endif>
        <path fill="var(--mark-ink, #FFFFFF)" d="M62.2 46.4A3.4 3.4 0 0 1 65.6 43L72.6 43A3.4 3.4 0 0 1 76 46.4L76 72.1A4.4 4.4 0 0 1 71.6 76.5L41 76.5A21 21 0 0 1 20 55.5L20 54.12A3.4 3.4 0 0 1 23.11 50.73L30.11 50.12A3.4 3.4 0 0 1 33.8 53.51L33.8 54.8A8.5 8.5 0 0 0 42.3 63.3L59.8 63.3A2.4 2.4 0 0 0 62.2 60.9Z" />
        <path fill="var(--mark-dots, #BEE9D1)" d="M35.1 20.1A2.4 2.4 0 0 1 38.5 20.1L45.9 27.5A2.4 2.4 0 0 1 45.9 30.9L38.5 38.3A2.4 2.4 0 0 1 35.1 38.3L27.7 30.9A2.4 2.4 0 0 1 27.7 27.5ZM57.7 20.1A2.4 2.4 0 0 1 61.1 20.1L68.5 27.5A2.4 2.4 0 0 1 68.5 30.9L61.1 38.3A2.4 2.4 0 0 1 57.7 38.3L50.3 30.9A2.4 2.4 0 0 1 50.3 27.5Z" />
    </g>
</svg>
