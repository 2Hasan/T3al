@props(['id', 'title', 'text' => null, 'columns' => false])

{{-- Each section of the page collects a stamp when it is reached. The last one gives the reward. --}}
<section id="{{ $id }}" aria-labelledby="{{ $id }}-title" {{ $attributes->merge(['class' => 'mx-auto max-w-6xl scroll-mt-20 px-4 py-14 sm:px-6 sm:py-20']) }}>
    <div @class(['grid gap-10 lg:grid-cols-[5fr_7fr] lg:gap-16' => $columns])>
        <div class="reveal">
            <span class="stamp-slot size-12" aria-hidden="true"><x-brand-mark round class="size-full" /></span>
            <h2 id="{{ $id }}-title" class="mt-5 max-w-2xl text-3xl leading-tight font-bold text-balance sm:text-4xl">{{ $title }}</h2>
            @if (filled($text))
                <p class="mt-3 max-w-xl text-lg leading-relaxed text-muted">{{ $text }}</p>
            @endif
        </div>
        <div @class(['mt-10 sm:mt-12' => ! $columns])>{{ $slot }}</div>
    </div>
</section>
