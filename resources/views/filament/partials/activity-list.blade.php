{{-- Operations one under the other. $undoableId marks the one that may be undone here. --}}
@php
    use App\Support\TimeAgo;

    $showCustomer ??= false;
    $showStaff ??= false;
    $undoableId ??= null;
@endphp

<ul class="divide-y divide-line">
    @foreach ($activities as $activity)
        @php
            $canUndo = $activity->id === $undoableId;
            $time = TimeAgo::label($activity->created_at);
            $staff = $showStaff ? ($activity->user?->name ?? __('app.former_member')) : null;
        @endphp
        <li class="flex items-center justify-between gap-3 py-3 first:pt-0 last:pb-0">
            <div class="min-w-0 flex-1">
                @if ($showCustomer)
                    <div class="flex min-w-0 items-center gap-3">
                        <x-ui.avatar :name="$activity->loyaltyCard->customer->name" />
                        <span class="min-w-0">
                            <bdi class="name text-sm font-medium text-ink">{{ $activity->loyaltyCard->customer->name }}</bdi>
                            <span @class(['block text-sm text-muted', 'line-through' => $activity->isReversed()])>{{ $activity->summary() }}</span>
                        </span>
                    </div>
                @else
                    @include('filament.partials.activity', ['activity' => $activity])
                @endif
                @if ($canUndo)
                    <p class="mt-1 ps-12 text-xs text-muted sm:hidden">{{ $time }}@if ($staff) · <bdi>{{ $staff }}</bdi>@endif</p>
                @endif
            </div>

            <div class="flex shrink-0 items-center gap-3 text-end">
                <div @class(['max-sm:hidden' => $canUndo])>
                    <time class="block text-xs text-muted" datetime="{{ $activity->created_at->toIso8601String() }}">{{ $time }}</time>
                    @if ($staff)
                        <bdi class="name ms-auto max-w-32 text-xs text-muted">{{ $staff }}</bdi>
                    @endif
                </div>
                @if ($canUndo)
                    <button type="button" wire:click="undo({{ $activity->id }})" wire:loading.attr="disabled" wire:target="undo" class="btn btn-line min-h-11 px-4 text-sm">
                        @svg('heroicon-o-arrow-uturn-left', 'size-4', ['aria-hidden' => 'true'])
                        {{ __('app.undo') }}
                    </button>
                @endif
            </div>
        </li>
    @endforeach
</ul>
