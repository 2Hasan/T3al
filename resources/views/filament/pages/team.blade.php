@php($pending = $this->pendingInvitations())

<x-filament-panels::page>
    <div class="grid items-start gap-5 wide:grid-cols-3">
        <div class="min-w-0 space-y-5 wide:col-span-2">
            <x-ui.card :title="__('app.team_members')" flush>
                <ul class="mt-3">
                    @foreach ($this->members() as $member)
                        <li wire:key="member-{{ $member['id'] }}" class="flex items-center gap-3 border-t border-line px-5 py-4 sm:px-6">
                            <x-ui.avatar :name="$member['name']" />
                            <div class="min-w-0 flex-1">
                                <p class="flex min-w-0 items-baseline gap-1.5">
                                    <bdi class="name font-medium text-ink">{{ $member['name'] }}</bdi>
                                    @if ($member['is_me'])
                                        <span class="shrink-0 text-sm text-muted">({{ __('app.you') }})</span>
                                    @endif
                                </p>
                                <p class="ltr break-words rtl:text-right text-sm text-muted">{{ $member['email'] }}</p>
                            </div>
                            <div class="flex shrink-0 flex-col items-end gap-1 sm:flex-row sm:items-center sm:gap-3">
                                <x-ui.pill :tone="$member['can_remove'] ? 'neutral' : 'good'">{{ $member['role'] }}</x-ui.pill>
                                @if ($member['can_remove'])
                                    <button type="button" wire:click="mountAction('remove', { member: {{ $member['id'] }} })" class="min-h-11 cursor-pointer rounded-lg px-2 text-sm font-medium text-bad-ink hover:underline">{{ __('app.team_remove') }}</button>
                                @endif
                            </div>
                        </li>
                    @endforeach
                </ul>
            </x-ui.card>

            @if ($pending->isNotEmpty())
                <x-ui.card :title="__('app.team_pending')" flush>
                    <ul class="mt-3">
                        @foreach ($pending as $invitation)
                            <li wire:key="invitation-{{ $invitation->id }}" class="flex flex-wrap items-center gap-3 border-t border-line px-5 py-4 sm:px-6">
                                <span class="flex size-10 shrink-0 items-center justify-center rounded-2xl bg-info text-info-ink" aria-hidden="true">@svg('heroicon-o-envelope', 'size-5')</span>
                                <div class="min-w-0 flex-1 basis-40">
                                    <p class="ltr break-words rtl:text-right font-medium text-ink">{{ $invitation->email }}</p>
                                    <p class="text-sm text-muted">{{ __('app.team_expires', ['date' => $invitation->expires_at->locale(app()->getLocale())->isoFormat('D MMMM')]) }}</p>
                                </div>
                                <div class="flex shrink-0 items-center gap-2">
                                    <button type="button" wire:click="resend({{ $invitation->id }})" wire:loading.attr="disabled" wire:target="resend({{ $invitation->id }})" class="btn btn-line min-h-11 px-4 text-sm">{{ __('app.team_resend') }}</button>
                                    <button type="button" wire:click="mountAction('revoke', { invitation: {{ $invitation->id }} })" class="min-h-11 cursor-pointer rounded-lg px-2 text-sm font-medium text-bad-ink hover:underline">{{ __('app.team_revoke') }}</button>
                                </div>
                            </li>
                        @endforeach
                    </ul>
                </x-ui.card>
            @endif
        </div>

        <x-ui.card :title="__('app.team_what_staff_can')">
            <ul class="space-y-3 text-sm">
                @foreach (['team_can_1' => true, 'team_can_2' => true, 'team_can_3' => true, 'team_cannot_1' => false, 'team_cannot_2' => false] as $line => $allowed)
                    <li class="flex items-start gap-2.5">
                        @svg($allowed ? 'heroicon-m-check-circle' : 'heroicon-m-x-circle', $allowed ? 'size-5 shrink-0 text-link' : 'size-5 shrink-0 text-muted', ['aria-hidden' => 'true'])
                        <span @class(['leading-relaxed', 'text-ink' => $allowed, 'text-muted' => ! $allowed])>
                            <span class="sr-only">{{ $allowed ? __('app.allowed') : __('app.not_allowed') }}:</span>
                            {{ __('app.'.$line) }}
                        </span>
                    </li>
                @endforeach
            </ul>
        </x-ui.card>
    </div>
</x-filament-panels::page>
