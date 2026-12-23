@props([
    'rows',
    'label',
    'unit',
    'column' => '',
    'highlight' => 'last',
    'decimals' => 0,
    'height' => 'h-44 sm:h-52',
])

@php
    /**
     * A column chart drawn in plain HTML. The whole band under a column reacts to the
     * pointer, the arrow keys move through the columns, and the same numbers are in a table.
     *
     * @var array<int, array{label: string, title: string, value: int|float}> $rows
     */
    $rows = array_values($rows);
    $count = count($rows);
    $values = array_column($rows, 'value');
    $max = $count === 0 ? 0 : max($values);

    // Three or four round steps, such as 0 / 5 / 10 / 15.
    $rough = max($max, 1) / 3;
    $power = 10 ** floor(log10($rough));
    $step = collect([1, 2, 5, 10])->map(fn (int $factor) => $factor * $power)->first(fn ($candidate) => $candidate >= $rough);
    $step = $decimals === 0 ? max(1, $step) : $step;
    $top = max($step, ceil($max / $step) * $step);
    $ticks = range(0, $top, $step);
    $format = fn (int|float $value): string => number_format($value, floor($value) == $value ? 0 : max(1, $decimals));

    $marked = match (true) {
        $max <= 0 => null,
        $highlight === 'max' => array_search($max, $values),
        $highlight === 'last' => $count - 1,
        default => null,
    };

    // Only as many labels as fit, counted back from the last one, for three widths of the chart
    // itself. In a long chart the last label is pushed inwards, so it needs more room.
    $isLong = $count > 14;
    $labelWidth = (max([0, ...array_map(fn (array $row): int => mb_strlen($row['label']), $rows)]) * (app()->getLocale() === 'ar' ? 5.3 : 6.3) + 4) * ($isLong ? 1.5 : 1);
    $labelEvery = fn (int $chartWidth): int => max(1, (int) ceil($labelWidth * $count / $chartWidth));
    $every = ['small' => $labelEvery(205), 'middle' => $labelEvery(264), 'wide' => max($labelEvery(408), (int) ceil($count / 7))];
@endphp

<figure {{ $attributes->merge(['class' => '@container min-w-0']) }}>
    <div x-data="{ active: null, last: {{ $count - 1 }} }"
         class="relative flex gap-2 rounded-lg"
         role="group" tabindex="0" aria-label="{{ $label }}. {{ __('app.chart_keys') }}"
         x-on:pointerleave="active = null" x-on:blur="active = null"
         x-on:keydown.escape="active = null"
         x-on:keydown.home.prevent="active = 0" x-on:keydown.end.prevent="active = last"
         x-on:keydown.right.prevent="active = Math.min(last, Math.max(0, (active ?? last) + (document.dir === 'rtl' ? -1 : 1)))"
         x-on:keydown.left.prevent="active = Math.min(last, Math.max(0, (active ?? last) + (document.dir === 'rtl' ? 1 : -1)))">
        {{-- Scale --}}
        <div class="relative mb-7 w-7 shrink-0 text-xs text-muted tabular-nums {{ $height }}" aria-hidden="true">
            @foreach ($ticks as $tick)
                <span class="absolute end-0 translate-y-1/2 leading-none" style="bottom: {{ $tick / $top * 100 }}%;">{{ $format($tick) }}</span>
            @endforeach
        </div>

        <div class="relative min-w-0 flex-1">
            <div class="pointer-events-none absolute inset-x-0 top-0 {{ $height }}" aria-hidden="true">
                @foreach ($ticks as $tick)
                    <span class="absolute inset-x-0 border-t {{ $tick == 0 ? 'border-line-strong' : 'border-line' }}" style="bottom: {{ $tick / $top * 100 }}%;"></span>
                @endforeach
            </div>

            <div class="relative flex">
                @foreach ($rows as $index => $row)
                    @php($share = $row['value'] / $top * 100)
                    <div class="group relative min-w-0 flex-1" x-on:pointerenter="active = {{ $index }}" x-on:click="active = {{ $index }}">
                        <div class="relative flex items-end justify-center px-px transition-colors {{ $height }}" x-bind:class="active === {{ $index }} && 'bg-soft'">
                            @if ($row['value'] > 0)
                                <span class="block w-full max-w-6 rounded-t-[4px] bg-chart" style="height: max(3px, {{ $share }}%);"></span>
                            @endif
                            @if ($index === $marked)
                                <span class="absolute left-1/2 -translate-x-1/2 rounded bg-surface px-1 text-xs font-semibold text-ink" style="bottom: calc({{ $share }}% + 0.25rem);" x-show="active === null" aria-hidden="true">{{ $format($row['value']) }}</span>
                            @endif

                            <div x-cloak x-show="active === {{ $index }}"
                                 @class([
                                     'pointer-events-none absolute z-10 w-max max-w-44 rounded-xl border border-line bg-surface px-3 py-2 text-start shadow-lift',
                                     'start-0' => $index < $count / 4,
                                     'end-0' => $index >= $count * 3 / 4,
                                     'left-1/2 -translate-x-1/2' => $index >= $count / 4 && $index < $count * 3 / 4,
                                 ])
                                 style="bottom: calc({{ min($share, 62) }}% + 0.5rem);">
                                <span class="block text-sm font-semibold text-ink">{{ $format($row['value']) }} {{ $unit }}</span>
                                <span class="block text-xs text-muted">{{ $row['title'] }}</span>
                            </div>
                        </div>
                        <span @class(['flex h-7 items-end text-xs whitespace-nowrap text-muted', $isLong && $loop->last ? 'justify-end' : 'justify-center']) aria-hidden="true">
                            @php($shown = array_map(fn (int $step): bool => ($count - 1 - $index) % $step === 0, $every))
                            @if (in_array(true, $shown, true))
                                <span @class([
                                    '@max-[19rem]:hidden' => ! $shown['small'],
                                    '@min-[19rem]:@max-[28rem]:hidden' => ! $shown['middle'],
                                    '@min-[28rem]:hidden' => ! $shown['wide'],
                                ])>{{ $row['label'] }}</span>
                            @endif
                        </span>
                    </div>
                @endforeach
            </div>
        </div>

        <p class="sr-only" aria-live="polite">
            @foreach ($rows as $index => $row)
                <template x-if="active === {{ $index }}"><span>{{ $row['title'] }}: {{ $format($row['value']) }} {{ $unit }}</span></template>
            @endforeach
        </p>
    </div>

    <details class="mt-3 text-sm">
        <summary class="inline-flex min-h-11 cursor-pointer items-center rounded-control font-medium text-link">{{ __('app.show_as_table') }}</summary>
        <div class="mt-1 max-h-72 overflow-y-auto rounded-control border border-line">
            <table class="w-full text-start">
                <caption class="sr-only">{{ $label }}</caption>
                <thead class="sticky top-0 bg-soft text-xs text-muted">
                    <tr>
                        <th scope="col" class="px-4 py-2 text-start font-medium">{{ $column }}</th>
                        <th scope="col" class="px-4 py-2 text-end font-medium">{{ $unit }}</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-line">
                    @foreach ($rows as $row)
                        <tr>
                            <th scope="row" class="px-4 py-2 text-start font-normal text-ink">{{ $row['title'] }}</th>
                            <td class="px-4 py-2 text-end text-ink tabular-nums">{{ $format($row['value']) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </details>
</figure>
