@php
    ['state' => $state, 'isRequested' => $isRequested] = $apple;
    $isSetUp = $state !== 'off';
@endphp

<x-ui.card title="Apple Wallet" :description="__('app.wallet_for_iphone')">
    <x-slot:actions>
        @include('filament.admin.pages.wallet-state')
    </x-slot:actions>

    @if ($isSetUp)
        <div class="space-y-5">
            @include('filament.admin.pages.wallet-offer', ['platform' => 'apple', 'isOffered' => $apple['isOffered'], 'help' => __('app.wallet_offer_apple')])

            <dl class="grid gap-x-6 gap-y-3 text-sm sm:grid-cols-2">
                <div>
                    <dt class="text-muted">{{ __('app.wallet_identifier') }}</dt>
                    <dd class="ltr font-medium break-all text-ink rtl:text-right">{{ $apple['identifier'] }}</dd>
                </div>
                <div>
                    <dt class="text-muted">{{ __('app.wallet_team') }}</dt>
                    <dd class="ltr font-medium text-ink rtl:text-right">{{ $apple['team'] }}</dd>
                </div>
                @if ($apple['expiresOn'])
                    <div>
                        <dt class="text-muted">{{ __('app.wallet_certificate_ends') }}</dt>
                        <dd @class(['font-medium', 'text-ink' => in_array($state, ['on', 'hidden'], true), 'text-bad-ink' => in_array($state, ['ending', 'expired'], true)])>{{ $apple['expiresOn'] }}</dd>
                    </div>
                @endif
            </dl>

            @if ($state !== 'expired')
                @include('filament.admin.pages.wallet-buttons', ['platform' => 'apple', 'check' => 'checkApple'])
            @endif

            <details class="group border-t border-line pt-2" @if (in_array($state, ['ending', 'expired'], true) || $isRequested) open @endif>
                <summary class="flex min-h-11 cursor-pointer list-none items-center justify-between gap-3 text-sm font-semibold text-link [&::-webkit-details-marker]:hidden">
                    {{ __('app.wallet_renew_certificate') }}
                    @svg('heroicon-m-chevron-down', 'size-5 transition-transform group-open:rotate-180', ['aria-hidden' => 'true'])
                </summary>
                <p class="mb-4 text-sm leading-relaxed text-muted">{{ __('app.wallet_renew_certificate_help') }}</p>
                @include('filament.admin.pages.wallet-apple-steps')
            </details>
        </div>
    @else
        @include('filament.admin.pages.wallet-apple-steps')
    @endif
</x-ui.card>
