<footer class="border-t border-line">
    <div class="mx-auto grid max-w-6xl gap-8 px-4 py-10 sm:px-6 md:grid-cols-[1fr_auto] md:items-center">
        <div>
            <x-brand-lockup />
            <p class="mt-3 max-w-sm leading-relaxed text-muted">{{ __('app.footer_text') }}</p>
        </div>
        <nav class="-mx-3 flex flex-wrap" aria-label="{{ __('app.footer_menu') }}">
            @if ($loginUrl)
                <a href="{{ $loginUrl }}" class="inline-flex min-h-11 items-center rounded-control px-3 text-sm font-medium text-muted hover:text-ink">{{ __('app.nav_login') }}</a>
            @endif
            <a href="{{ route('privacy') }}" class="inline-flex min-h-11 items-center rounded-control px-3 text-sm font-medium text-muted hover:text-ink">{{ __('app.privacy') }}</a>
            @if ($whatsappUrl)
                <a href="{{ $whatsappUrl }}" target="_blank" rel="noopener noreferrer" class="inline-flex min-h-11 items-center rounded-control px-3 text-sm font-medium text-muted hover:text-ink">{{ __('app.contact_us') }}</a>
            @endif
            <x-locale-switch />
        </nav>
    </div>
    <p class="mx-auto max-w-6xl px-4 pb-8 text-sm text-muted sm:px-6">© {{ now()->year }} T3al. {{ __('app.footer_rights') }}</p>
</footer>
