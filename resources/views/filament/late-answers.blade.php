{{-- A save waits only for the first of the field updates that are still on their way. One that
     answers after the save would draw the form as it was before it, without the messages that
     say what is wrong. Such an answer is dropped, as Livewire does with older field updates. --}}
<script>
    document.addEventListener('livewire:init', () => {
        const updates = new Set();

        Livewire.interceptMessage(({ message, onSend, onFinish }) => {
            onSend(() => {
                const actions = message.getActions();

                if (actions.every((action) => action.metadata.type === 'model.live')) {
                    updates.add(message);

                    return;
                }

                updates.forEach((update) => update.component === message.component && actions[0].supersedes?.add(update));
            });

            onFinish(() => updates.delete(message));
        });
    });
</script>
