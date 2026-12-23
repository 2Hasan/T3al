@php($shop = $invitation->merchant)

<x-public-layout :title="__('app.invite_accept_heading', ['shop' => $shop->name])" :shop="$shop">
    <x-slot:head>
        <meta name="robots" content="noindex">
    </x-slot:head>

    <div class="card p-6 sm:p-8">
        <h1 class="text-2xl leading-snug font-bold">{{ __('app.invite_accept_heading', ['shop' => $shop->name]) }}</h1>
        <p class="mt-2 leading-relaxed text-muted">
            {{ $hasAccount ? __('app.invite_existing_account') : __('app.invite_new_account') }}
        </p>

        <form method="POST" action="{{ route('invitations.accept', $token) }}" class="mt-6 space-y-5" novalidate>
            @csrf

            <div>
                <label for="email" class="field-label">{{ __('app.email') }}</label>
                <input id="email" type="email" value="{{ $invitation->email }}" readonly autocomplete="username" class="field ltr bg-soft text-start text-muted">
            </div>

            @unless ($hasAccount)
                <div>
                    <label for="name" class="field-label">{{ __('app.your_name') }}</label>
                    <input id="name" name="name" type="text" required maxlength="60" autocomplete="name" value="{{ old('name') }}" class="field"
                           @error('name') aria-invalid="true" aria-describedby="name-error" @enderror>
                    @error('name')<p id="name-error" class="field-error">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label for="password" class="field-label">{{ __('app.invite_choose_password') }}</label>
                    <input id="password" name="password" type="password" required minlength="8" autocomplete="new-password" class="field ltr text-start"
                           aria-describedby="password-help" @error('password') aria-invalid="true" @enderror>
                    @error('password')
                        <p id="password-help" class="field-error">{{ $message }}</p>
                    @else
                        <p id="password-help" class="mt-1.5 text-sm text-muted">{{ __('app.password_help') }}</p>
                    @enderror
                </div>
                <div>
                    <label for="password_confirmation" class="field-label">{{ __('app.invite_confirm_password') }}</label>
                    <input id="password_confirmation" name="password_confirmation" type="password" required minlength="8" autocomplete="new-password" class="field ltr text-start">
                </div>
            @endunless

            <button type="submit" class="btn btn-primary btn-lg w-full">{{ $hasAccount ? __('app.invite_join') : __('app.invite_create_and_join') }}</button>
        </form>
    </div>
</x-public-layout>
