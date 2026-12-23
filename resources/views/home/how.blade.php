<x-home.section id="how" :title="__('app.how_title')" :text="__('app.how_text')">
    <ol class="grid gap-5 md:grid-cols-3">
        @foreach (['1', '2', '3'] as $step)
            <li class="reveal card flex flex-col overflow-hidden" style="--d: {{ $loop->index * 110 }}ms">
                <div class="flex h-56 items-center justify-center bg-soft px-6" aria-hidden="true">
                    @if ($step === '1')
                        <div class="w-full max-w-60 space-y-2.5">
                            <div class="rounded-control border border-line-strong bg-surface px-4 py-2.5">
                                <span class="block text-xs text-muted">{{ __('app.phone_number') }}</span>
                                <span class="ltr block rtl:text-right font-semibold tabular-nums">3612 3456</span>
                            </div>
                            <div class="rounded-control border border-line-strong bg-surface px-4 py-2.5">
                                <span class="block text-xs text-muted">{{ __('app.name') }}</span>
                                <span class="block font-semibold">{{ __('app.demo_customer') }}</span>
                            </div>
                            <div class="rounded-control bg-accent py-2.5 text-center text-sm font-semibold text-accent-ink">{{ __('app.register_customer') }}</div>
                        </div>
                    @elseif ($step === '2')
                        <div class="relative size-40">
                            <img src="{{ $demoQrCode }}" alt="" class="absolute inset-6 size-28">
                            <span class="absolute start-0 top-0 size-9 rounded-ss-2xl border-s-4 border-t-4 border-mint-500"></span>
                            <span class="absolute end-0 top-0 size-9 rounded-se-2xl border-e-4 border-t-4 border-mint-500"></span>
                            <span class="absolute start-0 bottom-0 size-9 rounded-es-2xl border-s-4 border-b-4 border-mint-500"></span>
                            <span class="absolute end-0 bottom-0 size-9 rounded-ee-2xl border-e-4 border-b-4 border-mint-500"></span>
                            <span class="absolute -end-10 -bottom-3 inline-flex items-center gap-1.5 rounded-full bg-accent py-2 ps-2.5 pe-4 text-sm font-semibold whitespace-nowrap text-accent-ink shadow-lift">
                                @svg('heroicon-s-check-circle', 'size-5')
                                {{ trans_choice('app.stamps_added', 1, ['count' => 1]) }}
                            </span>
                        </div>
                    @else
                        <div class="w-full max-w-60">
                            <div class="grid grid-cols-5 gap-2">
                                @for ($stamp = 1; $stamp <= 10; $stamp++)
                                    <span class="flex aspect-square items-center justify-center rounded-full bg-mint-800 text-mint-100"><x-stamp-icon name="coffee" class="size-[58%]" /></span>
                                @endfor
                            </div>
                            <div class="mt-4 flex items-center gap-3 rounded-control bg-warn px-4 py-3 text-warn-ink">
                                @svg('heroicon-o-gift', 'size-6 shrink-0')
                                <span class="font-semibold">{{ __('app.demo_reward') }}</span>
                            </div>
                        </div>
                    @endif
                </div>
                <div class="flex-1 border-t border-line p-6">
                    <h3 class="flex items-baseline gap-2 text-lg font-semibold"><span class="text-link tabular-nums">{{ $step }}.</span> {{ __('app.how_'.$step.'_title') }}</h3>
                    <p class="mt-2 leading-relaxed text-muted">{{ __('app.how_'.$step.'_text') }}</p>
                </div>
            </li>
        @endforeach
    </ol>
</x-home.section>
