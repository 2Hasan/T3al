@props(['title' => null, 'description' => null, 'flush' => false])

@php($hasBody = $slot->hasActualContent())

<section {{ $attributes->merge(['class' => 'card min-w-0']) }}>
    @if (filled($title) || isset($actions))
        <header @class(['flex items-center justify-between gap-4 px-5 pt-5 sm:px-6', 'pb-5' => ! $hasBody])>
            <div class="min-w-0">
                <h2 class="text-base font-semibold text-ink">{{ $title }}</h2>
                @if (filled($description))
                    <p class="mt-0.5 text-sm text-muted">{{ $description }}</p>
                @endif
            </div>
            @isset($actions)
                <div class="-my-2.5 flex shrink-0 items-center gap-2">{{ $actions }}</div>
            @endisset
        </header>
    @endif

    @if ($hasBody)
        <div @class(['px-5 py-5 sm:px-6' => ! $flush, 'pt-4' => ! $flush && filled($title)])>
            {{ $slot }}
        </div>
    @endif
</section>
