<x-ui.card :title="__('app.mail_uses')">
    <x-slot:actions>
        @if ($isConfigured)
            <x-ui.pill tone="good" icon="heroicon-m-check-circle">{{ __('app.mail_is_on') }}</x-ui.pill>
        @else
            <x-ui.pill tone="warn">{{ __('app.mail_is_off') }}</x-ui.pill>
        @endif
    </x-slot:actions>

    <ul class="space-y-4">
        @foreach ([
            'heroicon-o-user-plus' => 'invite',
            'heroicon-o-key' => 'reset',
            'heroicon-o-calendar-days' => 'reminder',
        ] as $icon => $use)
            <li class="flex items-start gap-3">
                <span class="flex size-10 shrink-0 items-center justify-center rounded-xl bg-tint text-tint-ink" aria-hidden="true">@svg($icon, 'size-5')</span>
                <p class="min-w-0">
                    <span class="block text-sm font-medium text-ink">{{ __('app.mail_use_'.$use) }}</span>
                    <span class="block text-sm leading-relaxed text-muted">{{ __('app.mail_use_'.$use.'_text') }}</span>
                </p>
            </li>
        @endforeach
    </ul>
</x-ui.card>
