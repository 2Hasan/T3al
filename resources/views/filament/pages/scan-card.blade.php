@php
    use App\Actions\AddStamp;
    use App\Support\BahrainPhone;

    $card = $this->card;
@endphp

<x-filament-panels::page>
    <div class="grid grid-cols-1 items-start gap-5 md:grid-cols-2 wide:grid-cols-5">
        {{-- Find a card. On phones it makes room for the open card. --}}
        <div @class(['min-w-0 space-y-5 md:sticky md:top-20 lg:top-6 wide:col-span-2', 'hidden md:block' => $card])>
            <section class="card p-4 sm:p-5">
                <div wire:ignore x-data="cardScanner" x-on:session-ended.window="stop()">
                    <div class="relative isolate mx-auto aspect-square w-full max-w-sm overflow-hidden rounded-card bg-mint-950 text-mint-100">
                        <video x-ref="video" x-show="running" class="absolute inset-0 size-full object-cover" playsinline muted></video>

                        <div x-show="running" class="pointer-events-none absolute inset-[14%] z-10" aria-hidden="true">
                            <span class="absolute start-0 top-0 size-10 rounded-ss-2xl border-s-4 border-t-4 border-mint-200"></span>
                            <span class="absolute end-0 top-0 size-10 rounded-se-2xl border-e-4 border-t-4 border-mint-200"></span>
                            <span class="absolute start-0 bottom-0 size-10 rounded-es-2xl border-s-4 border-b-4 border-mint-200"></span>
                            <span class="absolute end-0 bottom-0 size-10 rounded-ee-2xl border-e-4 border-b-4 border-mint-200"></span>
                        </div>

                        <button type="button" x-show="! running" x-on:click="start()" x-bind:disabled="starting"
                                class="absolute inset-0 flex w-full cursor-pointer flex-col items-center justify-center gap-4 p-6 text-center hover:bg-mint-900">
                            <span class="flex size-20 items-center justify-center rounded-full bg-mint-200 text-mint-950" aria-hidden="true">
                                @svg('heroicon-o-qr-code', 'size-10')
                            </span>
                            <span class="text-lg font-semibold" x-text="starting ? @js(__('app.camera_starting')) : @js(__('app.scan_with_camera'))">{{ __('app.scan_with_camera') }}</span>
                            <span class="max-w-60 text-sm leading-relaxed text-balance">{{ __('app.scan_with_camera_help') }}</span>
                        </button>

                        <div x-show="running" x-cloak class="absolute inset-x-0 bottom-0 z-10 flex items-center justify-center gap-2 p-3">
                            <button type="button" x-on:click="stop(true)" class="btn min-h-11 bg-white/95 text-sm text-mint-950">{{ __('app.stop_camera') }}</button>
                            <button type="button" x-show="hasLight" x-on:click="toggleLight()" x-bind:aria-pressed="light" class="btn min-h-11 bg-white/95 text-sm text-mint-950">{{ __('app.camera_light') }}</button>
                        </div>
                    </div>
                    <p x-show="error" x-cloak x-text="error" role="alert" class="mt-3 rounded-control bg-warn p-3 text-sm leading-relaxed text-warn-ink"></p>
                </div>

                <form wire:submit="lookup" class="mt-5">
                    <label for="card-search" class="field-label">{{ __('app.search_by_phone') }}</label>
                    <div class="flex gap-2">
                        <input id="card-search" type="text" wire:model="search" class="field ltr min-w-0 flex-1 text-start" inputmode="tel" autocomplete="off" placeholder="{{ __('app.phone_placeholder') }}"
                               aria-describedby="card-search-error" @error('search') aria-invalid="true" @enderror>
                        <button type="submit" class="btn btn-primary shrink-0">
                            @svg('heroicon-o-magnifying-glass', 'size-5', ['aria-hidden' => 'true'])
                            {{ __('app.search') }}
                        </button>
                    </div>
                    <div id="card-search-error" aria-live="polite">
                        @error('search')
                            <p class="field-error">{{ $message }}</p>
                        @enderror
                    </div>
                    @if ($unknownPhone)
                        <button type="button" class="btn btn-soft mt-3 w-full" wire:click="mountAction('registerCustomer', { phone: @js($unknownPhone) })">
                            @svg('heroicon-o-user-plus', 'size-5', ['aria-hidden' => 'true'])
                            {{ __('app.register_this_phone') }}
                        </button>
                    @endif
                </form>
            </section>
        </div>

        <div class="min-w-0 space-y-5 wide:col-span-3">
            @if ($card)
                @php
                    $program = $card->loyaltyProgram;
                    $offers = $this->offers();
                @endphp

                <section class="card p-4 sm:p-6" wire:key="card-{{ $card->id }}">
                    <header class="flex items-center gap-3">
                        <x-ui.avatar :name="$card->customer->name" size="size-12" />
                        <div class="min-w-0 flex-1">
                            <h2><bdi class="name text-lg font-semibold text-ink">{{ $card->customer->name }}</bdi></h2>
                            <p class="ltr text-sm rtl:text-right text-muted">{{ BahrainPhone::format($card->customer->phone) }}</p>
                        </div>
                        <button type="button" wire:click="clear" aria-label="{{ __('app.next_customer') }}" class="btn btn-line shrink-0 px-4 text-sm">
                            <span class="sm:hidden">{{ __('app.next_customer_short') }}</span>
                            <span class="max-sm:hidden">{{ __('app.next_customer') }}</span>
                            @svg('heroicon-m-chevron-right', 'size-5 rtl:rotate-180', ['aria-hidden' => 'true'])
                        </button>
                    </header>

                    @if ($card->rewards_available > 0)
                        <div class="mt-5 flex flex-wrap items-center gap-x-4 gap-y-3 rounded-card bg-warn p-4 text-warn-ink">
                            @svg('heroicon-o-gift', 'size-7 shrink-0', ['aria-hidden' => 'true'])
                            <p class="min-w-0 flex-1 basis-40">
                                <span class="block font-semibold">{{ trans_choice('app.has_rewards', $card->rewards_available, ['count' => $card->rewards_available]) }}</span>
                                <span class="block text-sm">{{ $program->reward_label }}</span>
                            </p>
                            <button type="button" wire:click="redeem" wire:loading.attr="disabled" wire:target="redeem" class="btn w-full bg-warn-ink text-warn sm:w-auto">{{ __('app.give_reward') }}</button>
                        </div>
                    @endif

                    <div class="mt-5">
                        <x-loyalty-card
                            :shop="$card->merchant->name"
                            :logo="$card->merchant->logoUrl()"
                            :program="$program->name"
                            :reward="$program->reward_label"
                            :required="$program->stamps_required"
                            :stamps="$card->stamps"
                            :background="$program->background_color"
                            :foreground="$program->foreground_color"
                            :label="$program->label_color"
                            :icon="$program->stamp_icon"
                        />
                    </div>

                    @if ($offers->isNotEmpty())
                        <ul class="mt-4 space-y-2">
                            @foreach ($offers as $offer)
                                <li class="flex items-start gap-3 rounded-control bg-tint p-3 text-sm text-tint-ink">
                                    @svg('heroicon-o-sparkles', 'mt-0.5 size-5 shrink-0', ['aria-hidden' => 'true'])
                                    <span class="min-w-0"><b class="font-semibold">{{ $offer->name }}</b><span class="block leading-relaxed">{{ $offer->summary() }}</span></span>
                                </li>
                            @endforeach
                        </ul>
                    @endif

                    <fieldset class="mt-5">
                        <legend class="field-label">{{ __('app.how_many_stamps') }}</legend>
                        <div class="grid grid-cols-5 gap-2">
                            @for ($number = 1; $number <= AddStamp::MAX_STAMPS_PER_SCAN; $number++)
                                <label class="cursor-pointer">
                                    <input type="radio" name="quantity" value="{{ $number }}" wire:model.live="quantity" class="peer sr-only">
                                    <span class="flex min-h-12 items-center justify-center rounded-control border border-line-strong bg-surface text-lg font-semibold text-ink peer-checked:border-accent peer-checked:bg-tint peer-checked:text-tint-ink peer-focus-visible:outline-3 peer-focus-visible:outline-offset-2 peer-focus-visible:outline-mint-500">{{ $number }}</span>
                                </label>
                            @endfor
                        </div>
                    </fieldset>
                    <button type="button" wire:click="addStamp" wire:loading.attr="disabled" wire:target="addStamp, quantity" class="btn btn-primary btn-lg mt-3 w-full">
                        @svg('heroicon-o-check-badge', 'size-6', ['aria-hidden' => 'true'])
                        {{ trans_choice('app.add_stamps', $quantity, ['count' => $quantity]) }}
                    </button>
                </section>

                @if ($this->canTakeOrders())
                    <x-ui.card :title="__('app.new_order')" :description="__('app.new_order_from_till')">
                        <form wire:submit="submitOrder" class="grid gap-4 sm:grid-cols-[9rem_1fr_auto] sm:items-start">
                            <div>
                                <label for="order-number" class="field-label">{{ __('app.order_number') }}</label>
                                <input id="order-number" type="text" inputmode="numeric" autocomplete="off" wire:model="orderNumber" class="field ltr text-start" @error('orderNumber') aria-invalid="true" @enderror>
                                @error('orderNumber')
                                    <p class="field-error">{{ $message }}</p>
                                @enderror
                            </div>
                            <div>
                                <label for="order-note" class="field-label">{{ __('app.order_note') }}</label>
                                <input id="order-note" type="text" autocomplete="off" wire:model="orderNote" class="field" placeholder="{{ __('app.order_note_placeholder') }}" @error('orderNote') aria-invalid="true" @enderror>
                                @error('orderNote')
                                    <p class="field-error">{{ $message }}</p>
                                @enderror
                            </div>
                            <button type="submit" class="btn btn-soft sm:mt-7">{{ __('app.add_order') }}</button>
                        </form>
                    </x-ui.card>
                @endif

                <x-ui.card :title="__('app.card_on_phone')" :description="__('app.card_on_phone_help')">
                    <x-slot:actions>
                        <button type="button" wire:click="toggleCardLink" aria-expanded="{{ $showCardLink ? 'true' : 'false' }}" class="btn btn-line px-4 text-sm">
                            {{ $showCardLink ? __('app.hide') : __('app.show_card_link') }}
                        </button>
                    </x-slot:actions>

                    @if ($showCardLink && $this->cardLink)
                        @php($link = $this->cardLink)
                        <div class="flex flex-col items-center gap-5 sm:flex-row sm:items-center">
                            <img src="{{ $link['qrCode'] }}" alt="{{ __('app.card_link_qr') }}" class="size-52 shrink-0 rounded-card border border-line bg-white p-2">
                            <div class="flex w-full min-w-0 flex-col gap-3">
                                <p class="text-center text-sm leading-relaxed text-muted sm:text-start">{{ __('app.card_link_steps') }}</p>
                                <a href="{{ $link['whatsappUrl'] }}" target="_blank" rel="noopener noreferrer" class="btn btn-primary">
                                    @svg('heroicon-o-chat-bubble-left-right', 'size-5', ['aria-hidden' => 'true'])
                                    {{ __('app.send_whatsapp') }}
                                </a>
                                <a href="{{ $link['url'] }}" target="_blank" rel="noopener noreferrer" class="btn btn-line">{{ __('app.open_link') }}</a>
                            </div>
                        </div>
                    @endif
                </x-ui.card>

                @if ($this->activities->isNotEmpty())
                    <x-ui.card :title="__('app.card_history')">
                        @include('filament.partials.activity-list', ['activities' => $this->activities, 'undoableId' => $this->undoableId()])
                    </x-ui.card>
                @endif
            @else
                <x-ui.card :title="__('app.latest_operations')" :description="__('app.latest_operations_help')">
                    @if ($this->recentActivities->isEmpty())
                        <x-ui.empty icon="heroicon-o-qr-code" :title="__('app.no_activity')" :text="__('app.no_activity_till')">
                            <button type="button" class="btn btn-soft" wire:click="mountAction('registerCustomer')">{{ __('app.register_customer') }}</button>
                        </x-ui.empty>
                    @else
                        @include('filament.partials.activity-list', ['activities' => $this->recentActivities, 'showCustomer' => true, 'showStaff' => true])
                    @endif
                </x-ui.card>
            @endif
        </div>
    </div>

    @script
    <script>
        Alpine.data('cardScanner', () => ({
            running: false,
            starting: false,
            cancelled: false,
            hasLight: false,
            light: false,
            error: null,
            stream: null,
            decoder: null,
            timer: null,
            refused: { text: null, seenAt: 0 },
            canvas: document.createElement('canvas'),

            init() {
                // A till that scans with the camera should not have to press the button for every customer.
                this.onClosed = () => this.remembered() && this.start();
                window.addEventListener('card-closed', this.onClosed);
                window.addEventListener('card-opened', this.onOpened = () => this.stop());

                if (this.remembered() && ! @js((bool) $card)) {
                    this.start();
                }
            },

            destroy() {
                window.removeEventListener('card-closed', this.onClosed);
                window.removeEventListener('card-opened', this.onOpened);
                this.stop();
            },

            remembered() {
                try { return localStorage.getItem('t3al-camera') === 'on'; } catch { return false; }
            },

            remember(value) {
                try { localStorage.setItem('t3al-camera', value); } catch {}
            },

            async start() {
                if (this.running || this.starting) return;

                this.error = null;

                if (! navigator.mediaDevices?.getUserMedia) {
                    this.error = @js(__('app.camera_needs_https'));
                    return;
                }

                this.starting = true;
                this.cancelled = false;

                try {
                    await this.loadDecoder();
                    this.stream = await navigator.mediaDevices.getUserMedia({
                        audio: false,
                        video: { facingMode: { ideal: 'environment' }, width: { ideal: 1280 }, height: { ideal: 720 } },
                    });

                    // A card was opened while the browser was still asking for permission.
                    if (this.cancelled) return this.stop();

                    this.$refs.video.srcObject = this.stream;
                    await this.$refs.video.play();
                    this.running = true;
                    this.hasLight = Boolean(this.stream.getVideoTracks()[0]?.getCapabilities?.().torch);
                    this.remember('on');
                    this.scan();
                } catch (exception) {
                    this.stop();
                    this.remember('off');
                    this.error = {
                        NotAllowedError: @js(__('app.camera_denied')),
                        NotFoundError: @js(__('app.camera_missing')),
                        ScannerNotLoaded: @js(__('app.scanner_load_failed')),
                    }[exception.name] ?? @js(__('app.camera_failed'));
                } finally {
                    this.starting = false;
                }
            },

            stop(byPerson = false) {
                this.cancelled = true;
                clearTimeout(this.timer);
                this.stream?.getTracks().forEach((track) => track.stop());
                this.stream = null;
                this.running = false;
                this.light = false;
                this.hasLight = false;

                if (byPerson) this.remember('off');
            },

            async toggleLight() {
                try {
                    await this.stream.getVideoTracks()[0].applyConstraints({ advanced: [{ torch: ! this.light }] });
                    this.light = ! this.light;
                } catch {
                    this.hasLight = false;
                }
            },

            async loadDecoder() {
                if (this.decoder) return;

                if (! window.Html5Qrcode) {
                    await new Promise((resolve, reject) => {
                        const script = document.createElement('script');
                        script.src = @js(asset('vendor/html5-qrcode/html5-qrcode-2.3.8.min.js'));
                        script.onload = resolve;
                        script.onerror = () => reject(Object.assign(new Error('The scanner did not load.'), { name: 'ScannerNotLoaded' }));
                        document.head.appendChild(script);
                    });
                }

                // The library picks the browser's own QR reader when there is one, and its own otherwise.
                const holder = document.createElement('div');
                holder.id = 'card-scanner-decoder';
                holder.hidden = true;
                document.body.appendChild(holder);
                this.decoder = new Html5Qrcode(holder.id, {
                    formatsToSupport: [Html5QrcodeSupportedFormats.QR_CODE],
                    useBarCodeDetectorIfSupported: true,
                    verbose: false,
                }).qrcode;
                holder.remove();
            },

            // Looks at the camera a few times a second until a card opens.
            async scan() {
                if (! this.running) return;

                const text = await this.read();
                let pause = 160;

                if (text && this.running && ! this.wasRefused(text)) {
                    navigator.vibrate?.(60);

                    try {
                        await $wire.lookupScanned(text);

                        // The camera went off when the card opened.
                        if ($wire.cardId) return;

                        this.refused = { text, seenAt: Date.now() };
                    } catch {
                        pause = 2000;
                    }
                }

                if (this.running) this.timer = setTimeout(() => this.scan(), pause);
            },

            // Reads the middle square of the picture, where the frame is drawn.
            async read() {
                const video = this.$refs.video;

                if (video.videoWidth === 0) return null;

                const side = Math.min(video.videoWidth, video.videoHeight);
                const size = Math.min(side, 640);
                this.canvas.width = this.canvas.height = size;
                this.canvas.getContext('2d', { willReadFrequently: true })
                    .drawImage(video, (video.videoWidth - side) / 2, (video.videoHeight - side) / 2, side, side, 0, 0, size, size);

                try {
                    return (await this.decoder.decodeAsync(this.canvas))?.text ?? null;
                } catch {
                    return null; // No code in this picture.
                }
            },

            // A code that is not one of the shop's cards is looked up once, not again for every
            // picture it stays in.
            wasRefused(text) {
                if (text !== this.refused.text || Date.now() - this.refused.seenAt > 3000) return false;

                this.refused.seenAt = Date.now();

                return true;
            },
        }));
    </script>
    @endscript
</x-filament-panels::page>
