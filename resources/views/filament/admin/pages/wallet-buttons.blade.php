<div class="flex flex-wrap gap-2">
    <button type="button" wire:click="mountAction('tryCard', { platform: '{{ $platform }}' })" class="btn btn-soft min-h-11 px-4 text-sm">
        @svg('heroicon-o-device-phone-mobile', 'size-5', ['aria-hidden' => 'true'])
        {{ __('app.wallet_try') }}
    </button>
    <button type="button" wire:click="mountAction('{{ $check }}')" wire:loading.attr="disabled" wire:target="mountAction('{{ $check }}')" class="btn btn-line min-h-11 px-4 text-sm">
        {{ __('app.wallet_check') }}
    </button>
</div>
