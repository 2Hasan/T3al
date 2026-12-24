@php
    $shop = $getRecord();
    $owner = $shop->owners->first();
@endphp

<div class="flex min-w-0 items-center gap-3 py-1 sm:px-3">
    <x-ui.avatar :name="$shop->name" :image="$shop->logoUrl()" />
    <span class="min-w-0">
        <bdi class="name text-sm font-semibold text-ink">{{ $shop->name }}</bdi>
        <bdi class="name text-xs text-muted">{{ $owner?->name ?? __('app.no_owner') }}</bdi>
    </span>
</div>
