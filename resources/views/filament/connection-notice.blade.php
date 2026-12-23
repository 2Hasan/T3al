{{-- Says so when the internet drops or the session ends. The panel's own messages need a working request, so they stay silent in both cases. --}}
<div x-data="connectionNotice">
    <div x-show="offline" x-cloak role="alert" data-connection-notice
         class="fixed inset-x-4 bottom-[calc(6.5rem+env(safe-area-inset-bottom))] z-50 mx-auto flex max-w-md items-center gap-3 rounded-card border border-line-strong bg-warn p-4 text-warn-ink shadow-lift lg:bottom-6">
        @svg('heroicon-o-signal-slash', 'size-6 shrink-0', ['aria-hidden' => 'true'])
        <p class="min-w-0 leading-relaxed">
            <span class="block font-semibold">{{ __('app.connection_lost') }}</span>
            <span class="block text-sm">{{ __('app.connection_lost_help') }}</span>
        </p>
    </div>

    <dialog x-ref="sessionEnded" role="alertdialog" aria-labelledby="session-ended-title" aria-describedby="session-ended-help" x-on:cancel.prevent
            class="m-auto w-[calc(100%-2rem)] max-w-sm rounded-panel bg-surface p-6 text-center text-ink shadow-lift backdrop:bg-mint-950/50">
        <span class="mx-auto flex size-14 items-center justify-center rounded-2xl bg-tint text-tint-ink" aria-hidden="true">@svg('heroicon-o-clock', 'size-7')</span>
        <h2 id="session-ended-title" class="mt-4 text-lg font-semibold">{{ __('app.session_ended') }}</h2>
        <p id="session-ended-help" class="mt-2 leading-relaxed text-muted">{{ __('app.session_ended_help') }}</p>
        <button type="button" x-on:click="window.location.reload()" class="btn btn-primary mt-5 w-full">{{ __('app.refresh_page') }}</button>
    </dialog>
</div>

<script>
    document.addEventListener('alpine:init', () => {
        Alpine.data('connectionNotice', () => ({
            offline: false,
            checking: false,

            init() {
                window.addEventListener('offline', () => this.check());
                window.addEventListener('online', () => this.check());

                Livewire.interceptRequest(({ onError, onFailure }) => {
                    onFailure(() => this.check());
                    onError(({ response, preventDefault }) => {
                        if (response?.status !== 419) return;

                        preventDefault();
                        window.dispatchEvent(new CustomEvent('session-ended'));
                        if (! this.$refs.sessionEnded.open) this.$refs.sessionEnded.showModal();
                    });
                });
            },

            // Asks the site for a tiny file, and keeps asking until it answers.
            async check() {
                if (this.checking) return;

                this.checking = true;

                try {
                    await fetch(@js(asset('favicon.svg')), { method: 'HEAD', cache: 'no-store' });
                    this.offline = false;
                } catch {
                    this.offline = true;
                    setTimeout(() => this.check(), 4000);
                } finally {
                    this.checking = false;
                }
            },
        }));
    });
</script>
