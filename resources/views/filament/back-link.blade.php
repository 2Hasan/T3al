{{-- Above the heading of an inner page: the list it was opened from. --}}
<a href="{{ $url }}" class="-ms-1 mb-0.5 inline-flex min-h-11 items-center gap-1 text-sm font-medium text-muted hover:text-ink sm:min-h-8">
    @svg('heroicon-m-chevron-left', 'size-5 rtl:rotate-180', ['aria-hidden' => 'true'])
    <span class="sr-only">{{ __('app.back_to', ['page' => $label]) }}</span>
    <span aria-hidden="true">{{ $label }}</span>
</a>
