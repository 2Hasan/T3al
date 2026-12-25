<x-public-layout :title="$program->name.' · '.$shop->name" :shop="$shop">
    <x-slot:head>
        <meta name="robots" content="noindex">
        <meta name="mobile-web-app-capable" content="yes">
        <meta name="apple-mobile-web-app-title" content="{{ $shop->name }}">
        <link rel="manifest" href="{{ route('cards.manifest', $card) }}">
    </x-slot:head>

    <h1 class="sr-only">{{ __('app.card_page_title', ['name' => $card->customer->name, 'shop' => $shop->name]) }}</h1>
    <p id="card-news" class="sr-only" role="status"></p>

    <div id="card-status" class="space-y-4">{!! $live['status'] !!}</div>

    <section class="card mt-4 px-6 py-6 text-center">
        <h2 class="text-lg font-semibold">{{ __('app.show_code') }}</h2>
        <p class="mt-1 text-sm text-muted">{{ __('app.show_code_text') }}</p>
        <img src="{{ $qrCode }}" alt="{{ __('app.card_qr') }}" width="280" height="280" class="mx-auto mt-2 w-full max-w-70">
        <p class="text-sm text-muted">{{ __('app.show_code_fallback') }}</p>

        @if ($wallets !== [])
            <div id="wallet" class="mt-5 border-t border-line pt-5">
                <p class="text-sm text-muted">{{ $takesOrders ? __('app.wallet_keep_orders') : __('app.wallet_keep') }}</p>
                <div class="mt-4 flex flex-wrap justify-center gap-4">
                    @foreach ($wallets as $wallet)
                        <x-wallet-button :$wallet :href="route('cards.'.$wallet, $card)" :data-wallet="$wallet" class="transition-opacity aria-busy:opacity-60" />
                    @endforeach
                </div>
                {{-- Shown by the script when the browser is going to ask. --}}
                <p data-wallet-allow hidden class="mt-3 text-sm text-muted">{{ __('app.wallet_allow') }}</p>
                @if (session('walletFailed'))
                    <p role="alert" class="field-error mt-3">{{ __('app.wallet_add_failed') }}</p>
                @endif
            </div>
        @endif
    </section>

    @if ($pushKey)
        {{-- Filled in by the script, because only the browser knows what this phone can do. --}}
        <section id="notice" class="card mt-4 p-5" hidden>
            <div class="flex items-start gap-4">
                <span class="flex size-11 shrink-0 items-center justify-center rounded-2xl bg-tint text-tint-ink" aria-hidden="true">@svg('heroicon-o-bell', 'size-6')</span>
                <div class="min-w-0 flex-1">
                    <h2 class="font-semibold">{{ __('app.notice_title') }}</h2>
                    <div data-state="off" hidden>
                        <p class="mt-1 text-sm leading-relaxed text-muted">{{ __('app.notice_text') }}</p>
                        <button type="button" data-turn="on" class="btn btn-primary mt-3 w-full">{{ __('app.notice_turn_on') }}</button>
                    </div>
                    <div data-state="on" hidden>
                        <p class="mt-1 text-sm leading-relaxed text-muted">{{ __('app.notice_on') }}</p>
                        <button type="button" data-turn="off" class="btn btn-quiet -ms-3 mt-1 min-h-11 px-3 text-sm">{{ __('app.notice_turn_off') }}</button>
                    </div>
                    <p data-state="blocked" hidden class="mt-1 text-sm leading-relaxed text-muted">{{ __('app.notice_blocked') }}</p>
                    <p data-state="browser" hidden class="mt-1 text-sm leading-relaxed text-muted">{{ __('app.notice_browser') }}</p>
                    <div data-state="iphone" hidden>
                        <p class="mt-1 text-sm leading-relaxed text-muted">{{ __('app.notice_iphone') }}</p>
                        <ol class="mt-3 space-y-2 text-sm">
                            <li class="flex items-center gap-2.5">
                                <span class="flex size-7 shrink-0 items-center justify-center rounded-full bg-tint font-semibold text-tint-ink" aria-hidden="true">1</span>
                                <span>{{ __('app.notice_iphone_1') }}</span>
                                @svg('heroicon-o-arrow-up-on-square', 'size-5 shrink-0 text-link', ['aria-hidden' => 'true'])
                            </li>
                            <li class="flex items-center gap-2.5">
                                <span class="flex size-7 shrink-0 items-center justify-center rounded-full bg-tint font-semibold text-tint-ink" aria-hidden="true">2</span>
                                <span>{{ __('app.notice_iphone_2') }}</span>
                            </li>
                            <li class="flex items-center gap-2.5">
                                <span class="flex size-7 shrink-0 items-center justify-center rounded-full bg-tint font-semibold text-tint-ink" aria-hidden="true">3</span>
                                <span>{{ __('app.notice_iphone_3') }}</span>
                            </li>
                        </ol>
                    </div>
                    <p data-error hidden role="alert" class="field-error">{{ __('app.notice_failed') }}</p>
                </div>
            </div>
        </section>
    @endif

    <div id="card-details" class="mt-4 space-y-4">{!! $live['details'] !!}</div>

    @if (filled($program->terms))
        <details class="card group mt-4">
            <summary class="flex min-h-14 cursor-pointer list-none items-center justify-between gap-3 px-5 font-medium [&::-webkit-details-marker]:hidden">
                {{ __('app.terms') }}
                @svg('heroicon-m-chevron-down', 'size-5 shrink-0 text-muted transition-transform group-open:rotate-180', ['aria-hidden' => 'true'])
            </summary>
            <p class="px-5 pb-5 text-sm leading-relaxed whitespace-pre-line text-muted"><bdi>{{ $program->terms }}</bdi></p>
        </details>
    @endif

    {{-- Keeps the page up to date: new stamps, and the order when it is ready. --}}
    <script>
        (() => {
            const address = @js(route('cards.live', $card, absolute: false));
            const words = @js(['stamp' => __('app.new_stamp_arrived'), 'ready' => __('app.your_order_ready')]);
            const status = document.getElementById('card-status');
            const details = document.getElementById('card-details');
            const news = document.getElementById('card-news');
            const title = document.title;
            let shown = @js(collect($live)->only('version', 'stamps', 'ready', 'open'));
            let failures = 0;
            let timer;

            const chime = () => {
                navigator.vibrate?.([200, 100, 200]);

                try {
                    const audio = new AudioContext();

                    [660, 880].forEach((pitch, index) => {
                        const tone = audio.createOscillator();
                        const volume = audio.createGain();
                        const start = audio.currentTime + index * 0.22;
                        tone.frequency.value = pitch;
                        volume.gain.setValueAtTime(0.0001, start);
                        volume.gain.exponentialRampToValueAtTime(0.35, start + 0.03);
                        volume.gain.exponentialRampToValueAtTime(0.0001, start + 0.5);
                        tone.connect(volume).connect(audio.destination);
                        tone.start(start);
                        tone.stop(start + 0.55);
                    });
                } catch {}
            };

            const show = (next) => {
                const newStamps = next.stamps - shown.stamps;
                const isReady = next.ready.some((id) => ! shown.ready.includes(id));

                status.innerHTML = next.status;
                details.innerHTML = next.details;

                if (newStamps > 0) {
                    [...status.querySelectorAll('[data-stamp]')].slice(-newStamps).forEach((stamp) => stamp.classList.add('motion-safe:animate-stamp'));
                    news.textContent = words.stamp;
                }

                if (isReady) {
                    news.textContent = words.ready;
                    window.scrollTo({ top: 0, behavior: 'smooth' });
                    chime();
                }

                document.title = next.ready.length ? `${words.ready} · ${title}` : title;
                shown = next;
            };

            const check = async () => {
                clearTimeout(timer);

                try {
                    const response = await fetch(address, { headers: { Accept: 'application/json' }, cache: 'no-store' });

                    // The shop renewed the link, so this address no longer exists.
                    if (response.status === 404) return location.reload();

                    if (! response.ok) throw new Error(`The server answered ${response.status}.`);

                    const next = await response.json();
                    failures = 0;

                    if (next.version !== shown.version) show(next);
                } catch {
                    failures++;
                }

                // Coming back to the page also checks, so two checks may end at the same time.
                clearTimeout(timer);
                timer = setTimeout(check, Math.min(60_000, (shown.open ? 8_000 : 30_000) * (failures + 1)));
            };

            timer = setTimeout(check, 8_000);
            document.addEventListener('visibilitychange', () => document.visibilityState === 'visible' && check());
            window.addEventListener('online', check);
        })();
    </script>

    @if ($pushKey)
        {{-- "Tell me when my order is ready" for this phone. --}}
        <script>
            (() => {
                const box = document.getElementById('notice');
                const address = @js(route('cards.notifications.store', $card, absolute: false));
                const key = @js($pushKey);
                const remembered = @js('t3al-notice-'.$card->code);
                const isIphone = /iPhone|iPad|iPod/.test(navigator.userAgent) || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
                const isInstalled = window.matchMedia('(display-mode: standalone)').matches || navigator.standalone === true;
                const isSupported = 'serviceWorker' in navigator && 'PushManager' in window && 'Notification' in window;

                const show = (state) => {
                    box.hidden = false;
                    box.querySelectorAll('[data-state]').forEach((part) => part.hidden = part.dataset.state !== state);
                    box.querySelector('[data-error]').hidden = true;
                };

                const memory = {
                    get: () => { try { return localStorage.getItem(remembered); } catch { return null; } },
                    set: (choice) => { try { localStorage.setItem(remembered, choice); } catch {} },
                };

                const send = (method, body) => fetch(address, {
                    method,
                    headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
                    body: JSON.stringify(body),
                }).then((response) => {
                    if (! response.ok) throw new Error(`The server answered ${response.status}.`);
                });

                const applicationKey = () => {
                    const text = atob(key.replaceAll('-', '+').replaceAll('_', '/').padEnd(Math.ceil(key.length / 4) * 4, '='));

                    return Uint8Array.from(text, (letter) => letter.charCodeAt(0));
                };

                const subscribe = async () => {
                    const worker = await navigator.serviceWorker.register('/sw.js', { scope: '/c/' });
                    const ready = worker.active ? worker : await new Promise((resolve) => {
                        const starting = worker.installing ?? worker.waiting;
                        starting.addEventListener('statechange', () => starting.state === 'activated' && resolve(worker));
                    });
                    let subscription = await ready.pushManager.getSubscription();
                    const current = subscription?.options.applicationServerKey;

                    // A phone that signed up with an older key has to sign up again.
                    if (current && btoa(String.fromCharCode(...new Uint8Array(current))) !== btoa(String.fromCharCode(...applicationKey()))) {
                        await subscription.unsubscribe();
                        subscription = null;
                    }

                    subscription ??= await ready.pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: applicationKey() });
                    await send('POST', subscription.toJSON());
                };

                const turnOn = async () => {
                    if (await Notification.requestPermission() !== 'granted') {
                        return show(Notification.permission === 'denied' ? 'blocked' : 'off');
                    }

                    await subscribe();
                    memory.set('on');
                    show('on');
                };

                const turnOff = async () => {
                    const worker = await navigator.serviceWorker.getRegistration('/c/');
                    const subscription = await worker?.pushManager.getSubscription();

                    // Other shops' cards on this phone may still use it, so only this card is taken off.
                    if (subscription) await send('DELETE', { endpoint: subscription.endpoint });

                    memory.set('off');
                    show('off');
                };

                box.querySelectorAll('[data-turn]').forEach((button) => button.addEventListener('click', async () => {
                    button.disabled = true;

                    try {
                        await (button.dataset.turn === 'on' ? turnOn() : turnOff());
                    } catch {
                        box.querySelector('[data-error]').hidden = false;
                    } finally {
                        button.disabled = false;
                    }
                }));

                @if (in_array('google', $wallets, true))
                    // Google decides when its wallet shows a notice, and a browser shows it at once, so
                    // adding the card also asks for the browser's. The wallet opens whatever the answer
                    // is, and a second tap does not wait for one.
                    const walletLink = document.querySelector('[data-wallet="google"]');
                    const walletHint = document.querySelector('[data-wallet-allow]');

                    if (/Android/.test(navigator.userAgent) && isSupported && Notification.permission !== 'denied' && memory.get() === null) {
                        walletHint.hidden = Notification.permission === 'granted';

                        walletLink.addEventListener('click', async (event) => {
                            event.preventDefault();
                            walletLink.setAttribute('aria-busy', 'true');

                            const patience = new Promise((resolve) => setTimeout(resolve, 20_000));
                            await Promise.race([turnOn().catch(() => {}), patience]);

                            walletLink.removeAttribute('aria-busy');
                            walletHint.hidden = true;
                            location.assign(walletLink.href);
                        }, { once: true });
                    }
                @endif

                if (isIphone && ! isInstalled) return show('iphone');
                if (! isSupported) return show('browser');
                if (Notification.permission === 'denied') return show('blocked');
                if (Notification.permission !== 'granted' || memory.get() !== 'on') return show('off');

                show('on');
                subscribe().catch(() => show('off'));
            })();
        </script>
    @endif
</x-public-layout>
