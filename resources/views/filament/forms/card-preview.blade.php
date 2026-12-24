<div class="md:sticky md:top-20 lg:top-6">
    <x-ui.card :title="__('app.card_preview')" :description="__('app.card_preview_hint')">
        <x-loyalty-card
            :shop="$preview['shop']"
            :logo="$preview['logo']"
            :program="$preview['program']"
            :reward="$preview['reward']"
            :required="$preview['required']"
            :stamps="(int) max(1, round($preview['required'] * 0.4))"
            :background="$preview['background']"
            :foreground="$preview['foreground']"
            :label="$preview['label']"
            :icon="$preview['icon']"
        />
    </x-ui.card>
</div>
