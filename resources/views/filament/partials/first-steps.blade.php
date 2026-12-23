{{-- The first steps of a new shop. The next one stands out, and the list can be put away once the shop is running. --}}
@php
    $done = collect($steps)->where('done', true)->count();
    $next = collect($steps)->search(fn (array $step): bool => ! $step['done']);
@endphp

<x-ui.card :title="__('app.first_steps')" :description="__('app.first_steps_progress', ['done' => $done, 'total' => count($steps)])" :class="$class">
    @if ($canHide)
        <x-slot:actions>
            <button type="button" wire:click="hideFirstSteps" wire:loading.attr="disabled" class="inline-flex min-h-11 min-w-11 cursor-pointer items-center justify-end text-sm font-semibold text-link hover:underline">
                {{ __('app.hide') }}<span class="sr-only">: {{ __('app.first_steps') }}</span>
            </button>
        </x-slot:actions>
    @endif

    <div class="h-2 overflow-hidden rounded-full bg-tint" aria-hidden="true">
        <div class="h-full rounded-full bg-accent" style="width: {{ $done / count($steps) * 100 }}%;"></div>
    </div>

    <ol class="mt-4 space-y-1">
        @foreach ($steps as $step)
            <li>
                @if ($step['done'])
                    <span class="flex min-h-12 items-center gap-3 px-3 py-2 text-sm text-muted">
                        <span class="flex size-8 shrink-0 items-center justify-center rounded-full bg-tint text-tint-ink" aria-hidden="true">@svg('heroicon-m-check', 'size-4')</span>
                        <span class="line-through">{{ $step['label'] }}</span>
                        <span class="sr-only">{{ __('app.done') }}</span>
                    </span>
                @else
                    <a href="{{ $step['url'] }}" @class(['group flex min-h-12 items-center gap-3 rounded-control px-3 py-3 transition-colors', 'bg-tint' => $loop->index === $next, 'hover:bg-soft' => $loop->index !== $next])>
                        <span @class([
                            'flex size-8 shrink-0 items-center justify-center rounded-full text-sm font-semibold',
                            'bg-accent text-accent-ink' => $loop->index === $next,
                            'border-2 border-line-strong text-muted' => $loop->index !== $next,
                        ]) aria-hidden="true">{{ $loop->iteration }}</span>
                        <span class="min-w-0 flex-1">
                            <span class="block text-sm font-semibold text-ink group-hover:text-link sm:text-base">{{ $step['label'] }}</span>
                            <span class="block text-sm leading-relaxed text-muted">{{ $step['text'] }}</span>
                        </span>
                        @svg('heroicon-m-chevron-right', 'size-5 shrink-0 text-muted rtl:rotate-180', ['aria-hidden' => 'true'])
                    </a>
                @endif
            </li>
        @endforeach
    </ol>
</x-ui.card>
