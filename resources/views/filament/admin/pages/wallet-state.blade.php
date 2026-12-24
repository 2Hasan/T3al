@php
    [$tone, $icon] = [
        'off' => ['neutral', null],
        'on' => ['good', 'heroicon-m-check-circle'],
        'hidden' => ['info', 'heroicon-m-eye-slash'],
        'ending' => ['warn', 'heroicon-m-exclamation-triangle'],
        'expired' => ['bad', 'heroicon-m-x-circle'],
    ][$state];
@endphp

<x-ui.pill :tone="$tone" :icon="$icon">{{ __('app.wallet_state_'.$state) }}</x-ui.pill>
