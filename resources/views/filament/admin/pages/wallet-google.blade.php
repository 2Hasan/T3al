@php
    ['state' => $state, 'isConnected' => $isConnected] = $google;
    $isSetUp = $state !== 'off';
@endphp

<x-ui.card title="Google Wallet" :description="__('app.wallet_for_android')">
    <x-slot:actions>
        @include('filament.admin.pages.wallet-state')
    </x-slot:actions>

    @if ($state === 'on')
        <div class="space-y-5">
            @include('filament.admin.pages.wallet-offer', ['platform' => 'google', 'isOffered' => true, 'help' => __('app.wallet_offer_google')])

            <dl class="grid gap-3 text-sm">
                <div>
                    <dt class="text-muted">{{ __('app.wallet_issuer') }}</dt>
                    <dd class="ltr font-medium break-all text-ink rtl:text-right">{{ $google['issuer'] }}</dd>
                </div>
                <div>
                    <dt class="text-muted">{{ __('app.wallet_service_email') }}</dt>
                    <dd class="ltr font-medium break-all text-ink rtl:text-right">{{ $google['serviceEmail'] }}</dd>
                </div>
            </dl>

            @include('filament.admin.pages.wallet-buttons', ['platform' => 'google', 'check' => 'checkGoogle'])

            <div class="border-t border-line pt-2">
                <button type="button" wire:click="mountAction('connectGoogle')" class="flex min-h-11 w-full cursor-pointer items-center justify-between gap-3 text-sm font-semibold text-link">
                    {{ __('app.wallet_change') }}
                    @svg('heroicon-m-chevron-right', 'size-5 rtl:rotate-180', ['aria-hidden' => 'true'])
                </button>
            </div>
        </div>
    @else
        <ol class="space-y-6">
            <x-ui.step number="1" :title="__('app.wallet_google_account')" :text="__('app.wallet_google_account_help')" :done="$isSetUp" :current="! $isSetUp">
                <a href="https://pay.google.com/business/console" target="_blank" rel="noopener noreferrer" class="btn btn-line min-h-11 px-4 text-sm">
                    {{ __('app.wallet_open_console') }}
                    @svg('heroicon-m-arrow-top-right-on-square', 'size-4', ['aria-hidden' => 'true'])
                </a>
            </x-ui.step>

            <x-ui.step number="2" :title="__('app.wallet_google_key')" :text="__('app.wallet_google_key_help')" :done="$isSetUp">
                <div class="flex flex-wrap gap-2">
                    <a href="https://console.cloud.google.com/apis/library/walletobjects.googleapis.com" target="_blank" rel="noopener noreferrer" class="btn btn-line min-h-11 px-4 text-sm">
                        {{ __('app.wallet_open_api') }}
                        @svg('heroicon-m-arrow-top-right-on-square', 'size-4', ['aria-hidden' => 'true'])
                    </a>
                    <a href="https://console.cloud.google.com/iam-admin/serviceaccounts" target="_blank" rel="noopener noreferrer" class="btn btn-line min-h-11 px-4 text-sm">
                        {{ __('app.wallet_open_service_accounts') }}
                        @svg('heroicon-m-arrow-top-right-on-square', 'size-4', ['aria-hidden' => 'true'])
                    </a>
                </div>
            </x-ui.step>

            <x-ui.step number="3" :title="__('app.wallet_google_enter')" :text="__('app.wallet_google_enter_help')" :done="$isSetUp">
                <button type="button" wire:click="mountAction('connectGoogle')" @class(['btn min-h-11 px-4 text-sm', 'btn-primary' => ! $isSetUp, 'btn-line' => $isSetUp])>
                    {{ $isSetUp ? __('app.wallet_change') : __('app.wallet_google_connect') }}
                </button>
            </x-ui.step>

            <x-ui.step number="4" :title="__('app.wallet_google_invite')" :text="__('app.wallet_google_invite_help')" :done="$isConnected" :current="$isSetUp && ! $isConnected">
                @if ($isSetUp)
                    <x-ui.copy-line :value="$google['serviceEmail']" :label="__('app.wallet_service_email')" />
                    <button type="button" wire:click="mountAction('checkGoogle')" wire:loading.attr="disabled" wire:target="mountAction('checkGoogle')" @class(['btn min-h-11 px-4 text-sm', 'btn-primary' => ! $isConnected, 'btn-line' => $isConnected])>
                        {{ __('app.wallet_check') }}
                    </button>
                @endif
            </x-ui.step>

            <x-ui.step number="5" :title="__('app.wallet_google_publish')" :text="__('app.wallet_google_publish_help')" :current="$isConnected">
                @if ($isConnected)
                    <button type="button" wire:click="mountAction('tryCard', { platform: 'google' })" class="btn btn-soft min-h-11 px-4 text-sm">
                        @svg('heroicon-o-device-phone-mobile', 'size-5', ['aria-hidden' => 'true'])
                        {{ __('app.wallet_try') }}
                    </button>
                @endif
                @if ($isSetUp)
                    @include('filament.admin.pages.wallet-offer', ['platform' => 'google', 'isOffered' => false, 'help' => __('app.wallet_offer_google')])
                @endif
            </x-ui.step>
        </ol>
    @endif
</x-ui.card>
