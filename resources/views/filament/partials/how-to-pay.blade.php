{{-- How the shop pays its subscription. The admin sees the same card while typing the details. --}}
@php
    $hasBankDetails = filled($contact['iban'] ?? null) || filled($contact['benefit'] ?? null);
    $rows = [
        'bank_name' => [__('app.bank_name'), false],
        'account_name' => [__('app.account_name'), false],
        'iban' => [__('app.iban'), true],
        'benefit' => [__('app.benefit_number'), true],
    ];
@endphp

<div>
    @if ($hasBankDetails)
        <p class="text-sm leading-relaxed text-muted">{{ __('app.how_to_pay_text') }}</p>
        <dl class="mt-4 divide-y divide-line border-y border-line">
            @foreach ($rows as $detail => [$label, $copyable])
                @if (filled($contact[$detail] ?? null))
                    @php($shown = $detail === 'iban' ? trim(chunk_split(str_replace(' ', '', strtoupper($contact[$detail])), 4, ' ')) : $contact[$detail])
                    <div wire:key="pay-{{ $detail }}-{{ md5((string) $contact[$detail]) }}" class="flex items-center justify-between gap-3 py-3" x-data="{ copied: false }">
                        <div class="min-w-0">
                            <dt class="text-xs text-muted">{{ $label }}</dt>
                            <dd @class(['mt-0.5 font-medium text-ink', 'break-words' => ! $copyable, 'ltr text-sm tabular-nums rtl:text-right' => $copyable])>{{ $shown }}</dd>
                        </div>
                        @if ($copyable)
                            <button type="button" class="btn btn-line min-h-11 shrink-0 px-3 text-sm" x-on:click="navigator.clipboard.writeText(@js(str_replace(' ', '', (string) $contact[$detail]))); copied = true; setTimeout(() => copied = false, 2000)">
                                <span x-text="copied ? @js(__('app.copied')) : @js(__('app.copy'))">{{ __('app.copy') }}</span>
                                <span class="sr-only">{{ $label }}</span>
                            </button>
                        @endif
                    </div>
                @endif
            @endforeach
        </dl>
        @if (filled($contact['instructions'] ?? null))
            <p class="mt-4 text-sm leading-relaxed whitespace-pre-line text-ink"><bdi>{{ $contact['instructions'] }}</bdi></p>
        @endif
    @else
        <p class="text-sm leading-relaxed text-muted">{{ $payUrl ? __('app.how_to_pay_contact') : __('app.how_to_pay_missing') }}</p>
    @endif

    @if ($payUrl)
        <a href="{{ $payUrl }}" target="_blank" rel="noopener noreferrer" class="btn btn-primary mt-4 w-full">
            @svg('heroicon-o-chat-bubble-left-right', 'size-5', ['aria-hidden' => 'true'])
            {{ $hasBankDetails ? __('app.send_receipt') : __('app.contact_us') }}
        </a>
    @endif
</div>
