{{-- The page's own loyalty card: one stamp for each section, and the free trial as the reward. --}}
<section class="mx-auto max-w-6xl px-4 pt-14 pb-20 sm:px-6 sm:pt-20" aria-labelledby="reward-title">
    <div class="reveal relative isolate overflow-hidden rounded-panel bg-mint-200 px-6 py-12 text-center text-mint-950 sm:px-10 sm:py-16">
        <span class="absolute -end-20 -top-32 -z-10 size-80 rounded-full bg-mint-300/60" aria-hidden="true"></span>
        <span class="absolute -start-24 -bottom-40 -z-10 size-80 rounded-full bg-mint-100/70" aria-hidden="true"></span>

        <div class="flex justify-center gap-2.5 sm:gap-4" aria-hidden="true">
            @foreach (range(1, $plans->isNotEmpty() ? 4 : 3) as $stamp)
                <span class="stamp-slot size-12 border-mint-700 sm:size-16" style="--d: {{ $loop->index * 140 }}ms"><x-brand-mark round class="size-full" /></span>
            @endforeach
            <span class="stamp-slot size-12 border-mint-700 sm:size-16" style="--d: 640ms">
                <span class="flex size-full items-center justify-center rounded-full bg-mint-950 text-mint-200">@svg('heroicon-s-gift', 'size-1/2')</span>
            </span>
        </div>

        <h2 id="reward-title" class="mx-auto mt-8 max-w-2xl text-3xl leading-tight font-bold text-balance sm:text-5xl sm:leading-tight">{{ trans_choice('app.reward_title', $trialDays, ['count' => $trialDays]) }}</h2>
        <p class="mx-auto mt-4 max-w-xl text-lg leading-relaxed">{{ __('app.reward_text') }}</p>
        <a href="{{ $startUrl }}" class="btn btn-primary btn-lg mt-8">{{ $loginUrl ? __('app.reward_cta') : __('app.nav_dashboard') }}</a>
    </div>
</section>
