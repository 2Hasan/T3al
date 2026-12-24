{{-- Whether customers see the "add to wallet" button on their card page. --}}
<div class="flex items-center justify-between gap-4 rounded-control bg-soft px-4 py-3">
    <p class="min-w-0">
        <span id="offer-{{ $platform }}" class="block text-sm font-medium text-ink">{{ __('app.wallet_offer') }}</span>
        <span class="block text-sm leading-relaxed text-muted">{{ $help }}</span>
    </p>
    <button type="button" role="switch" aria-checked="{{ $isOffered ? 'true' : 'false' }}" aria-labelledby="offer-{{ $platform }}"
            wire:click="offer('{{ $platform }}', {{ $isOffered ? 'false' : 'true' }})" wire:loading.attr="disabled"
            @class(['fi-toggle', 'fi-toggle-on fi-color fi-color-primary fi-bg-color-600 dark:fi-bg-color-500 fi-text-color-600' => $isOffered, 'fi-toggle-off' => ! $isOffered])>
        <div><div aria-hidden="true"></div><div aria-hidden="true"></div></div>
    </button>
</div>
