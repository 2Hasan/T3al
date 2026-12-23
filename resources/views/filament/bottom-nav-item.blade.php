<li class="flex justify-center">
    <a href="{{ $item['url'] }}" @if ($item['active']) aria-current="page" @endif
       @class([
           'flex min-h-16 w-full flex-col items-center justify-end gap-0.5 pb-1.5 text-xs',
           'font-semibold text-link' => $item['active'],
           'font-medium text-muted' => ! $item['active'],
       ])>
        <span @class(['flex h-8 w-14 items-center justify-center rounded-full', 'bg-tint text-tint-ink' => $item['active']]) aria-hidden="true">
            @svg($item['icon'], 'size-6')
        </span>
        <span class="max-w-full truncate px-1 leading-5 max-[22rem]:px-0 max-[22rem]:text-[0.6875rem]">{{ $item['label'] }}</span>
    </a>
</li>
