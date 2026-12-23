@props([
    'shop',
    'program',
    'reward',
    'required' => 10,
    'stamps' => 0,
    'rewards' => 0,
    'background' => '#134533',
    'foreground' => '#BEE9D1',
    'label' => '#D3E8DC',
    'icon' => 'smile',
    'logo' => null,
    'customer' => null,
    'animate' => false,
])

@php
    use App\Support\Contrast;

    $required = max(1, (int) $required);
    $stamps = min($required, max(0, (int) $stamps));
    $left = $required - $stamps;

    // The shop picks the colours, so every text colour is checked against its background.
    $text = Contrast::readable($foreground, $background);
    $soft = Contrast::readable($label, $background);
    $ring = Contrast::readable($label, $background, 3.0);
    $onStamp = Contrast::readable($background, $foreground, 3.0);

    // Rows of equal length, so no stamp is left alone on the last one.
    $rows = match (true) {
        $required <= 6 => 1,
        $required <= 14 => 2,
        default => 3,
    };
    $columns = (int) ceil($required / $rows);
    $dense = $columns > 6;
@endphp

{{-- One card face for the whole product: marketing page, customer page, till and designer. --}}
<div {{ $attributes->merge(['class' => 'relative isolate overflow-hidden rounded-panel p-5 text-start sm:p-6']) }}
     style="background-color: {{ $background }}; color: {{ $text }};">
    <span class="pointer-events-none absolute -end-20 -top-28 -z-10 size-64 rounded-full opacity-10" style="background-color: {{ $foreground }};" aria-hidden="true"></span>

    <div class="flex items-center justify-between gap-3">
        <div class="flex min-w-0 items-center gap-3">
            <span class="flex size-11 shrink-0 items-center justify-center overflow-hidden rounded-2xl" style="background-color: {{ $foreground }}; color: {{ $onStamp }};" aria-hidden="true">
                @if ($logo)
                    <img src="{{ $logo }}" alt="" class="size-full object-cover">
                @else
                    <x-stamp-icon :name="$icon" class="size-6" />
                @endif
            </span>
            <span class="min-w-0">
                <bdi class="name text-base font-semibold">{{ $shop }}</bdi>
                <bdi class="name text-sm" style="color: {{ $soft }};">{{ $program }}</bdi>
            </span>
        </div>

        <span class="shrink-0 text-end leading-none tabular-nums" dir="ltr">
            <span class="text-2xl font-bold">{{ $stamps }}</span><span class="text-sm" style="color: {{ $soft }};">/{{ $required }}</span>
        </span>
    </div>

    <div class="mt-5 grid {{ $dense ? 'gap-1.5' : 'gap-2.5' }}" style="grid-template-columns: repeat({{ $columns }}, minmax(0, 1fr));"
         role="img" aria-label="{{ __('app.stamps_of', ['count' => $stamps, 'total' => $required]) }}">
        @for ($i = 1; $i <= $required; $i++)
            @php($filled = $i <= $stamps)
            <span @if ($filled) data-stamp @endif class="flex aspect-square items-center justify-center rounded-full {{ $filled ? '' : 'border-2 border-dashed' }} {{ $filled && $animate ? 'motion-safe:animate-stamp' : '' }}"
                  style="{{ $filled
                      ? 'background-color: '.$foreground.'; color: '.$onStamp.';'
                      : 'border-color: color-mix(in srgb, '.$ring.' 60%, transparent); color: '.$soft.';' }}{{ $animate ? ' animation-delay: '.($i * 90).'ms;' : '' }}">
                @if ($filled)
                    <x-stamp-icon :name="$icon" :class="$dense ? 'size-[62%]' : 'size-[58%]'" />
                @elseif ($i === $required)
                    @svg('heroicon-s-gift', $dense ? 'size-[56%]' : 'size-[48%]')
                @elseif (! $dense)
                    <span class="text-sm font-medium tabular-nums">{{ $i }}</span>
                @endif
            </span>
        @endfor
    </div>

    <div class="mt-5 flex items-end justify-between gap-4">
        <div class="min-w-0">
            <p class="text-sm" style="color: {{ $soft }};">
                {{ $rewards > 0 ? __('app.card_reward_ready') : trans_choice('app.card_stamps_left', $left, ['count' => $left]) }}
            </p>
            <p class="mt-0.5 text-lg leading-snug font-semibold break-words"><bdi>{{ $reward }}</bdi></p>
        </div>
        @if (filled($customer))
            <bdi class="name max-w-[45%] shrink-0 text-sm font-medium" style="color: {{ $soft }};">{{ $customer }}</bdi>
        @endif
    </div>
</div>
