{{-- The screen at the counter. It runs on a TV or a tablet all day, without anyone touching it. --}}
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" dir="{{ app()->getLocale() === 'ar' ? 'rtl' : 'ltr' }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="robots" content="noindex">
        <title>{{ __('app.screen_title', ['shop' => $shop->name]) }}</title>
        <x-head-icons :dark="false" />
        @vite(['resources/css/app.css'])
    </head>
    <body class="flex h-dvh flex-col antialiased">
        <header class="flex h-20 shrink-0 items-center justify-between gap-4 px-5 sm:px-8">
            <h1 class="flex min-w-0 items-center gap-4 text-[clamp(1.25rem,2.8vmin,2.25rem)] font-semibold">
                <x-ui.avatar :name="$shop->name" :image="$shop->logoUrl()" size="size-12" />
                <bdi class="name">{{ $shop->name }}</bdi>
            </h1>
            <div class="flex shrink-0 items-center gap-4">
                <button type="button" id="full-screen" class="btn btn-line text-sm">
                    @svg('heroicon-o-speaker-wave', 'size-5', ['aria-hidden' => 'true'])
                    <span class="max-sm:sr-only">{{ __('app.screen_start') }}</span>
                </button>
                <time id="clock" class="hidden text-[clamp(1.5rem,2.8vmin,2.25rem)] font-semibold tabular-nums sm:block" dir="ltr">{{ now()->setTimezone($shop->timezone)->format('H:i') }}</time>
            </div>
        </header>

        <p id="offline" role="alert" class="mx-5 mb-4 rounded-control bg-warn px-5 py-3 text-warn-ink sm:mx-8" hidden>{{ __('app.screen_offline') }}</p>

        <main class="grid min-h-0 flex-1 grid-rows-[3fr_2fr] gap-4 px-5 pb-5 sm:px-8 sm:pb-8 lg:grid-cols-[3fr_2fr] lg:grid-rows-none lg:gap-6">
            @foreach ([
                'ready' => ['panel' => 'bg-mint-800 text-white', 'number' => 'bg-white text-mint-950', 'icon' => 'heroicon-o-bell-alert'],
                'preparing' => ['panel' => 'border border-line bg-surface', 'number' => 'bg-warn text-warn-ink', 'icon' => 'heroicon-o-clock'],
            ] as $lane => $look)
                <section class="flex min-h-0 flex-col rounded-panel p-5 sm:p-8 {{ $look['panel'] }}" aria-labelledby="{{ $lane }}-title">
                    <h2 id="{{ $lane }}-title" class="flex shrink-0 items-center gap-3 text-[clamp(1.25rem,3.8vmin,3rem)] leading-tight font-semibold">
                        @svg($look['icon'], 'size-[1.25em]', ['aria-hidden' => 'true'])
                        {{ __('app.lane_'.$lane) }}
                    </h2>
                    <ul data-lane="{{ $lane }}" data-look="{{ $look['number'] }}" @if ($lane === 'ready') aria-live="polite" @endif class="mt-5 grid min-h-0 flex-1 content-start gap-3 overflow-hidden sm:mt-6 sm:gap-4"></ul>
                    <p data-empty="{{ $lane }}" class="m-auto max-w-[24em] pb-8 text-center text-[clamp(1.125rem,2.8vmin,2.25rem)] leading-relaxed text-balance" hidden>{{ __('app.screen_'.$lane.'_empty') }}</p>
                </section>
            @endforeach
        </main>

        <script>
            (() => {
                const address = @js(route('display.live', $token, absolute: false));
                const zone = @js($shop->timezone);
                const clock = document.getElementById('clock');
                const offline = document.getElementById('offline');
                const start = document.getElementById('full-screen');
                let lanes = @js($lanes);
                let known = new Set(lanes.ready.map((order) => order.id));
                let failures = 0;
                let audio = null;

                // The largest size at which every number of a lane fits: one is read from across the
                // room, twenty share the space, and none is cut off on a small or upright screen.
                const fit = (list, orders) => {
                    const digits = Math.max(2, ...orders.map((order) => String(order.number).length));
                    const gap = parseFloat(getComputedStyle(list).columnGap);
                    let best = { columns: 1, size: 0, row: 0 };

                    for (let columns = 1; columns <= 8; columns++) {
                        const rows = Math.ceil(orders.length / columns);
                        const width = (list.clientWidth - gap * (columns - 1)) / columns;
                        const height = (list.clientHeight - gap * (rows - 1)) / rows;
                        const size = Math.floor(Math.min(window.innerHeight * 0.26, width / (digits * 0.68 + 0.5), height / 1.62));

                        if (size > best.size) best = { columns, size, row: Math.min(height, size * 2.2) };
                    }

                    return best;
                };

                const draw = (fresh = new Set()) => {
                    document.querySelectorAll('[data-lane]').forEach((list) => {
                        const orders = lanes[list.dataset.lane];
                        list.hidden = orders.length === 0;
                        document.querySelector(`[data-empty="${list.dataset.lane}"]`).hidden = orders.length > 0;

                        // Emptied first, so that the old numbers do not count in the measuring.
                        list.replaceChildren();
                        const { columns, size, row } = fit(list, orders);
                        list.style.gridTemplateColumns = `repeat(${columns}, minmax(0, 1fr))`;
                        list.style.gridAutoRows = `${row}px`;
                        list.replaceChildren(...orders.map((order) => {
                            const item = document.createElement('li');
                            item.className = `flex items-center justify-center rounded-[min(0.35em,1.5rem)] px-[0.2em] py-[0.18em] font-bold leading-tight tabular-nums ${list.dataset.look}`;
                            item.style.fontSize = `${size}px`;
                            item.textContent = order.number;

                            if (fresh.has(order.id)) item.classList.add('motion-safe:animate-stamp');

                            return item;
                        }));
                    });
                };

                const chime = () => {
                    if (audio?.state !== 'running') return;

                    [784, 988, 1319].forEach((pitch, index) => {
                        const tone = audio.createOscillator();
                        const volume = audio.createGain();
                        const at = audio.currentTime + index * 0.2;
                        tone.frequency.value = pitch;
                        volume.gain.setValueAtTime(0.0001, at);
                        volume.gain.exponentialRampToValueAtTime(0.5, at + 0.03);
                        volume.gain.exponentialRampToValueAtTime(0.0001, at + 0.7);
                        tone.connect(volume).connect(audio.destination);
                        tone.start(at);
                        tone.stop(at + 0.75);
                    });
                };

                const check = async () => {
                    try {
                        const response = await fetch(address, { headers: { Accept: 'application/json' }, cache: 'no-store' });

                        if (! response.ok) throw new Error(`The server answered ${response.status}.`);

                        lanes = await response.json();
                        failures = 0;

                        const fresh = new Set(lanes.ready.map((order) => order.id).filter((id) => ! known.has(id)));
                        known = new Set(lanes.ready.map((order) => order.id));
                        draw(fresh);

                        if (fresh.size > 0) chime();
                    } catch {
                        failures++;
                    }

                    offline.hidden = failures < 3;
                    setTimeout(check, failures > 10 ? 30_000 : 5_000);
                };

                const keepAwake = async () => {
                    try {
                        await navigator.wakeLock?.request('screen');
                    } catch {}
                };

                const tick = () => {
                    clock.textContent = new Date().toLocaleTimeString('en-GB', { hour: '2-digit', minute: '2-digit', timeZone: zone });
                };

                // Browsers allow sound and full screen only after somebody presses something.
                start.addEventListener('click', async () => {
                    audio ??= new AudioContext();
                    await audio.resume();
                    chime();
                    keepAwake();
                    start.hidden = true;
                    document.documentElement.requestFullscreen?.().catch(() => {});
                });

                document.addEventListener('visibilitychange', () => document.visibilityState === 'visible' && keepAwake());

                // Draws the numbers for the first time, and again whenever their space changes.
                new ResizeObserver(() => draw()).observe(document.querySelector('main'));
                tick();
                keepAwake();
                setInterval(tick, 10_000);
                setTimeout(check, 5_000);
            })();
        </script>
    </body>
</html>
