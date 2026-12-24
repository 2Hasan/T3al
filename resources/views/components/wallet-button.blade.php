@props(['wallet'])

{{-- The official "add to wallet" buttons. Apple and Google do not allow them to be redrawn. --}}
<a {{ $attributes->class(['rounded-lg' => $wallet === 'apple', 'rounded-full' => $wallet === 'google']) }}>
    <img src="{{ asset('wallet/'.$wallet.'-'.app()->getLocale().'.svg') }}" alt="{{ __('app.add_to_'.$wallet) }}" width="{{ ['apple' => 152, 'google' => 174][$wallet] }}" height="48">
</a>
