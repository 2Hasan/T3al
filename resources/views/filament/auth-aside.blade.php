{{-- Written before the form, so that the form is in its place from the first moment the page is shown. --}}
<aside class="auth-aside hidden p-3 lg:block">
    <div class="flex h-full flex-col items-center justify-center gap-10 rounded-panel bg-mint-100 p-10 text-mint-900 xl:p-16 dark:bg-mint-950 dark:text-mint-100">
        <div class="w-full max-w-md">
            <x-loyalty-card
                :shop="__('app.demo_shop')"
                :program="__('app.demo_program')"
                :reward="__('app.demo_reward')"
                :required="10"
                :stamps="7"
                icon="coffee"
                class="-rotate-2 shadow-lift"
            />
        </div>

        <div class="w-full max-w-md">
            <h2 class="text-2xl leading-relaxed font-bold">{{ __('app.auth_aside_title') }}</h2>
            <ul class="mt-5 space-y-3">
                @foreach (['auth_aside_1', 'auth_aside_2', 'auth_aside_3'] as $line)
                    <li class="flex items-start gap-3">
                        <span class="mt-1 flex size-5 shrink-0 items-center justify-center rounded-full bg-mint-700 text-white" aria-hidden="true">
                            @svg('heroicon-m-check', 'size-3.5')
                        </span>
                        <span class="leading-relaxed">{{ __('app.'.$line) }}</span>
                    </li>
                @endforeach
            </ul>
        </div>
    </div>
</aside>
