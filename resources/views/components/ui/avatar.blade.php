@props(['name', 'image' => null, 'size' => 'size-10'])

@if ($image)
    <img src="{{ $image }}" alt="" {{ $attributes->merge(['class' => $size.' shrink-0 rounded-2xl object-cover']) }}>
@else
    <span {{ $attributes->merge(['class' => $size.' flex shrink-0 items-center justify-center rounded-2xl bg-tint text-sm font-semibold text-tint-ink']) }} aria-hidden="true">{{ \App\Support\Initials::of($name) }}</span>
@endif
