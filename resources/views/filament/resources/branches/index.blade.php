@php
    use App\Filament\Pages\Subscription;
    use App\Support\Money;

    $shop = filament()->getTenant();
    $count = $this->branches->count();
@endphp

<x-filament-panels::page>
    <div class="grid items-start gap-5 wide:grid-cols-3">
        <section class="card min-w-0 wide:col-span-2" aria-label="{{ __('app.branches') }}">
            @if ($count === 0)
                <x-ui.empty icon="heroicon-o-map-pin" :title="__('app.no_branches')" :text="__('app.no_branches_help')" />
            @else
                <ul class="divide-y divide-line">
                    @foreach ($this->branches as $branch)
                        <li wire:key="branch-{{ $branch->id }}" class="flex flex-wrap items-center gap-x-4 gap-y-3 px-5 py-4 sm:px-6">
                            <span class="flex size-11 shrink-0 items-center justify-center rounded-2xl bg-tint text-tint-ink" aria-hidden="true">@svg('heroicon-o-map-pin', 'size-6')</span>
                            <span class="min-w-0 flex-1 basis-44">
                                <span class="block font-semibold break-words text-ink">{{ $branch->name }}</span>
                                <span class="block text-sm text-muted">{{ __('app.added_on_date', ['date' => $branch->created_at->timezone($shop->timezone)->locale(app()->getLocale())->isoFormat('D MMMM YYYY')]) }}</span>
                            </span>
                            <span class="flex shrink-0 items-center gap-2 max-sm:w-full max-sm:ps-15">
                                <button type="button" wire:click="mountAction('editBranch', { branch: {{ $branch->id }} })" class="btn btn-line min-h-11 px-4 text-sm">
                                    {{ __('app.edit') }}
                                    <span class="sr-only">{{ $branch->name }}</span>
                                </button>
                                @if ($count > 1)
                                    <button type="button" wire:click="mountAction('deleteBranch', { branch: {{ $branch->id }} })" class="btn btn-quiet min-h-11 px-3 text-sm text-bad-ink">
                                        {{ __('app.delete') }}
                                        <span class="sr-only">{{ $branch->name }}</span>
                                    </button>
                                @endif
                            </span>
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>

        @if ($shop->plan !== null)
            <x-ui.card :title="__('app.branches_bill')">
                <dl class="divide-y divide-line">
                    <div class="flex items-center justify-between gap-4 pb-3">
                        <dt class="text-sm text-muted">{{ __('app.branch_price') }}</dt>
                        <dd class="font-medium whitespace-nowrap text-ink">{{ Money::format($shop->plan->price_per_branch) }}</dd>
                    </div>
                    <div class="flex items-center justify-between gap-4 py-3">
                        <dt class="text-sm text-muted">{{ __('app.branches_number') }}</dt>
                        <dd class="font-medium text-ink">{{ $count }}</dd>
                    </div>
                    <div class="flex items-center justify-between gap-4 pt-3">
                        <dt class="font-medium text-ink">{{ __('app.monthly_amount') }}</dt>
                        <dd class="text-xl font-bold whitespace-nowrap text-ink">{{ Money::format($shop->monthlyAmount($count)) }}</dd>
                    </div>
                </dl>
                <a href="{{ Subscription::getUrl() }}" class="btn btn-soft mt-5 w-full">{{ __('app.open_subscription') }}</a>
            </x-ui.card>
        @endif
    </div>
</x-filament-panels::page>
