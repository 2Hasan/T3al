<x-public-layout :title="__('app.invite_closed_title')">
    <x-slot:head>
        <meta name="robots" content="noindex">
    </x-slot:head>

    <x-ui.card class="py-4">
        <x-ui.empty icon="heroicon-o-envelope" :title="__('app.invite_closed_title')" :text="$reason">
            <a href="{{ filament()->getPanel('merchant')->getLoginUrl() }}" class="btn btn-soft">{{ __('app.nav_login') }}</a>
        </x-ui.empty>
    </x-ui.card>
</x-public-layout>
