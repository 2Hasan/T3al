@php($contactUrl = \App\Support\SupportContact::whatsappUrl(__('app.support_hello')))

<x-public-layout :title="__('privacy.title').' · T3al'" width="max-w-3xl">
    <article class="pt-4">
        <h1 class="text-3xl leading-tight font-bold sm:text-4xl">{{ __('privacy.title') }}</h1>
        <p class="mt-3 max-w-prose text-lg leading-relaxed text-muted">{{ __('privacy.intro') }}</p>

        <div class="card mt-8 divide-y divide-line px-5 sm:px-8">
            @foreach (__('privacy.sections') as $section)
                <section class="py-6 sm:py-7">
                    <h2 class="text-xl font-semibold">{{ $section['title'] }}</h2>
                    @foreach ($section['lines'] as $line)
                        <p class="mt-3 max-w-prose leading-relaxed">{{ $line }}</p>
                    @endforeach
                </section>
            @endforeach
        </div>

        @if ($contactUrl)
            <p class="mt-6 flex flex-wrap items-center gap-x-4 gap-y-3">
                {{ __('privacy.contact') }}
                <a href="{{ $contactUrl }}" target="_blank" rel="noopener noreferrer" class="btn btn-line">
                    @svg('heroicon-o-chat-bubble-left-right', 'size-5', ['aria-hidden' => 'true'])
                    {{ __('app.contact_us') }}
                </a>
            </p>
        @endif
        <p class="mt-6 text-sm text-muted">{{ __('privacy.updated', ['date' => \Illuminate\Support\Carbon::create(2026, 12, 23)->locale(app()->getLocale())->isoFormat('D MMMM YYYY')]) }}</p>
    </article>
</x-public-layout>
