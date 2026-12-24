<x-filament-panels::page>
    @if ($problems->isEmpty())
        <div class="flex items-start gap-4 rounded-card bg-tint p-5 text-tint-ink" role="status">
            @svg('heroicon-o-check-circle', 'size-7 shrink-0', ['aria-hidden' => 'true'])
            <div>
                <p class="font-semibold">{{ __('app.health_all_good') }}</p>
                <p class="mt-0.5 text-sm leading-relaxed">{{ $suggestions->isEmpty() ? __('app.health_all_good_text') : __('app.health_suggestions_left') }}</p>
            </div>
        </div>
    @endif

    @foreach ([
        ['problems', $problems, 'heroicon-o-x-circle', 'bg-bad text-bad-ink'],
        ['suggestions', $suggestions, 'heroicon-o-exclamation-triangle', 'bg-warn text-warn-ink'],
        ['optional', $optional, 'heroicon-o-minus-circle', 'bg-soft text-muted'],
        ['working', $working, 'heroicon-o-check-circle', 'bg-tint text-tint-ink'],
    ] as [$group, $checks, $icon, $tone])
        @if ($checks->isNotEmpty())
            <x-ui.card :title="__('app.health_group_'.$group)" flush>
                <ul @class(['mt-3', 'md:grid md:grid-cols-2' => $group === 'working'])>
                    @foreach ($checks as $check)
                        <li class="flex items-start gap-4 border-t border-line px-5 py-4 sm:px-6">
                            <span class="flex size-10 shrink-0 items-center justify-center rounded-xl {{ $tone }}" aria-hidden="true">
                                @svg($icon, 'size-5')
                            </span>
                            <div class="min-w-0">
                                <p class="font-medium text-ink">{{ __('app.health_'.$check['key']) }}</p>
                                <p class="mt-0.5 text-sm leading-relaxed text-muted">
                                    {{ $check['state'] === 'good' ? __('app.health_'.$check['key'].'_ok') : __('app.health_'.$check['key'].'_fix') }}
                                    @if ($check['detail'])
                                        <span class="block">{{ $check['detail'] }}</span>
                                    @endif
                                </p>
                            </div>
                        </li>
                    @endforeach
                </ul>
            </x-ui.card>
        @endif
    @endforeach
</x-filament-panels::page>
