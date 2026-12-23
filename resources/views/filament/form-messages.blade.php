{{-- The browser's own "fill out this field" bubble speaks the language of the phone, not of the site.
     Switched off, every mistake is named beside its field, in the language the person chose, and
     goes away as soon as the field changes. --}}
<script>
    for (const moment of ['focusin', 'click']) {
        document.addEventListener(moment, ({ target }) => {
            const form = target.closest?.('form');

            if (form) form.noValidate = true;
        }, true);
    }

    document.addEventListener('input', ({ target }) => target.closest?.('.fi-fo-field')?.setAttribute('data-corrected', ''), true);
</script>
