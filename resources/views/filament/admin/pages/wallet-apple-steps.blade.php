<ol class="space-y-6">
    @unless ($isSetUp)
        <x-ui.step number="1" :title="__('app.wallet_apple_account')" :text="__('app.wallet_apple_account_help')" :done="$isRequested" :current="! $isRequested">
            <a href="https://developer.apple.com/programs/enroll/" target="_blank" rel="noopener noreferrer" class="btn btn-line min-h-11 px-4 text-sm">
                {{ __('app.wallet_open_enroll') }}
                @svg('heroicon-m-arrow-top-right-on-square', 'size-4', ['aria-hidden' => 'true'])
            </a>
        </x-ui.step>
    @endunless

    <x-ui.step :number="$isSetUp ? 1 : 2" :title="__('app.wallet_apple_request')" :text="__('app.wallet_apple_request_help')" :done="$isRequested" :current="$isSetUp && ! $isRequested">
        <button type="button" wire:click="mountAction('downloadRequest')" wire:loading.attr="disabled" wire:target="mountAction('downloadRequest')" class="btn btn-soft min-h-11 px-4 text-sm">
            @svg('heroicon-o-arrow-down-tray', 'size-5', ['aria-hidden' => 'true'])
            {{ __('app.wallet_download_request') }}
        </button>
    </x-ui.step>

    <x-ui.step :number="$isSetUp ? 2 : 3" :title="__('app.wallet_apple_create')" :current="$isRequested">
        <ul class="list-disc space-y-1.5 ps-5 text-sm leading-relaxed text-muted">
            <li>{{ __('app.wallet_apple_create_1') }}</li>
            <li>{{ $isSetUp ? __('app.wallet_apple_create_2_again') : __('app.wallet_apple_create_2') }}</li>
            <li>{{ __('app.wallet_apple_create_3') }}</li>
        </ul>
        <x-ui.copy-line :value="$apple['identifier']" :label="__('app.wallet_identifier')" />
        <a href="https://developer.apple.com/account/resources/certificates/list" target="_blank" rel="noopener noreferrer" class="btn btn-line min-h-11 px-4 text-sm">
            {{ __('app.wallet_open_certificates') }}
            @svg('heroicon-m-arrow-top-right-on-square', 'size-4', ['aria-hidden' => 'true'])
        </a>
    </x-ui.step>

    <x-ui.step :number="$isSetUp ? 3 : 4" :title="__('app.wallet_apple_upload')" :text="__('app.wallet_apple_upload_help')">
        <button type="button" wire:click="mountAction('uploadCertificate')" @class(['btn min-h-11 px-4 text-sm', 'btn-primary' => $isRequested, 'btn-soft' => ! $isRequested])>
            @svg('heroicon-o-arrow-up-tray', 'size-5', ['aria-hidden' => 'true'])
            {{ __('app.wallet_upload_certificate') }}
        </button>
    </x-ui.step>
</ol>
