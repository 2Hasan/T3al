<section class="mx-auto grid max-w-6xl items-center gap-12 px-4 pt-10 pb-14 sm:px-6 sm:pt-16 sm:pb-20 lg:grid-cols-[6fr_5fr] lg:gap-16">
    <div>
        <h1 class="text-4xl leading-[1.25] font-bold text-balance sm:text-5xl sm:leading-[1.2] lg:text-[3.5rem]">{{ __('app.hero_title') }}</h1>
        <p class="mt-5 max-w-xl text-lg leading-relaxed text-muted sm:text-xl sm:leading-relaxed">{{ __('app.hero_text') }}</p>

        <div class="mt-8 flex flex-col gap-3 sm:flex-row">
            <a href="{{ $startUrl }}" class="btn btn-primary btn-lg">{{ $loginUrl ? trans_choice('app.hero_start', $trialDays, ['count' => $trialDays]) : __('app.nav_dashboard') }}</a>
            <a href="#how" class="btn btn-line btn-lg">{{ __('app.hero_secondary') }}</a>
        </div>

        <ul class="mt-8 flex flex-wrap gap-x-6 gap-y-3 text-sm">
            @foreach (['hero_fact_1', 'hero_fact_2', 'hero_fact_3'] as $fact)
                <li class="flex items-center gap-2">
                    @svg('heroicon-m-check-circle', 'size-5 shrink-0 text-accent', ['aria-hidden' => 'true'])
                    {{ __('app.'.$fact) }}
                </li>
            @endforeach
        </ul>
    </div>

    {{-- The customer's phone with a real card on it. --}}
    <div class="relative isolate mx-auto w-full max-w-md" aria-hidden="true">
        <div class="absolute inset-x-0 top-10 bottom-0 -z-10 overflow-hidden rounded-panel bg-mint-200">
            <span class="absolute -end-20 -top-24 size-72 rounded-full bg-mint-300/60"></span>
            <span class="absolute -start-16 -bottom-24 size-56 rounded-full bg-mint-100/70"></span>
        </div>

        <div class="mx-auto w-[17.5rem] overflow-hidden rounded-t-[2.75rem] border-x-[0.6rem] border-t-[0.6rem] border-mint-950 bg-canvas sm:w-[19rem]">
            <div class="flex items-center justify-between px-6 pt-3 pb-2 text-xs font-semibold" dir="ltr">
                <span>9:41</span>
                <span class="h-5 w-20 rounded-full bg-mint-950"></span>
                @svg('heroicon-s-signal', 'size-4')
            </div>
            {{-- Room for the notice, which is wider than the phone and stands in front of it. --}}
            <div class="h-[4.75rem] sm:h-[5.25rem]"></div>
            <div class="space-y-3 px-3 pt-1">
                <div class="flex items-center gap-2.5 px-1 py-1">
                    <x-ui.avatar :name="__('app.demo_shop')" size="size-9" />
                    <span class="text-sm font-semibold">{{ __('app.demo_shop') }}</span>
                </div>
                <x-loyalty-card
                    :shop="__('app.demo_shop')"
                    :program="__('app.demo_program')"
                    :reward="__('app.demo_reward')"
                    :required="10"
                    :stamps="8"
                    icon="coffee"
                    animate
                    class="p-4! sm:p-5!"
                />
                <div class="card rounded-b-none border-b-0 px-4 pt-4 text-center">
                    <p class="text-sm font-semibold">{{ __('app.show_code') }}</p>
                    <div class="mx-auto mt-3 h-24 w-40 overflow-hidden"><img src="{{ $demoQrCode }}" alt="" class="w-full"></div>
                </div>
            </div>
        </div>

        <div class="motion-safe:animate-rise absolute inset-x-3 top-14 flex items-center gap-3 rounded-card border border-line bg-surface p-3 shadow-lift sm:inset-x-4 sm:p-4" style="animation-delay: 1.4s;">
            <span class="flex size-11 shrink-0 items-center justify-center rounded-2xl bg-accent text-accent-ink">@svg('heroicon-o-bell-alert', 'size-6')</span>
            <span class="min-w-0 flex-1">
                <span class="flex items-baseline justify-between gap-2">
                    <span class="one-line font-semibold">{{ __('app.push_ready_title', ['number' => 25]) }}</span>
                    <span class="shrink-0 text-xs text-muted">{{ __('app.now') }}</span>
                </span>
                <span class="one-line block text-sm text-muted">{{ __('app.push_ready_body', ['shop' => __('app.demo_shop')]) }}</span>
            </span>
        </div>
    </div>
</section>

<div class="border-y border-line bg-surface">
    <div class="mx-auto flex max-w-6xl flex-col gap-4 px-4 py-6 sm:px-6 lg:flex-row lg:items-center lg:justify-between">
        <p class="font-medium">{{ __('app.fits_title') }}</p>
        <ul class="flex flex-wrap gap-2">
            @foreach (['coffee' => 'fits_cafe', 'burger' => 'fits_restaurant', 'cake' => 'fits_bakery', 'scissors' => 'fits_salon', 'bolt' => 'fits_gym'] as $icon => $label)
                <li class="inline-flex items-center gap-2 rounded-full bg-tint py-2 ps-3 pe-4 text-sm font-medium text-tint-ink">
                    <x-stamp-icon :name="$icon" class="size-5" />
                    {{ __('app.'.$label) }}
                </li>
            @endforeach
        </ul>
    </div>
</div>
