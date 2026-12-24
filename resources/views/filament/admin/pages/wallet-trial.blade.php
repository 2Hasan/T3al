<div class="text-center">
    <p class="text-sm leading-relaxed text-muted">{{ __('app.wallet_try_'.$platform) }}</p>
    <img src="{{ $qrCode }}" alt="{{ __('app.wallet_try_qr') }}" class="mx-auto mt-4 size-56 rounded-card border border-line bg-white p-2">
    <p class="mt-3 text-sm text-muted">{{ __('app.wallet_try_limit') }}</p>
    <a href="{{ $url }}" target="_blank" rel="noopener" class="btn btn-soft mt-4 w-full">{{ __('app.wallet_try_here') }}</a>
</div>
