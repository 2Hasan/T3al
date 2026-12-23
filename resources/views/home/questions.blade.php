<div @class(['border-t border-line bg-surface' => $plans->isNotEmpty()])>
    <x-home.section id="questions" :title="__('app.questions_title')" :text="$whatsappUrl ? __('app.questions_text') : null" columns>
        <div class="reveal divide-y divide-line border-y border-line">
            @foreach (range(1, 6) as $question)
                <details class="group" name="questions">
                    <summary class="flex min-h-16 cursor-pointer list-none items-center justify-between gap-4 py-4 text-lg font-medium hover:text-link [&::-webkit-details-marker]:hidden">
                        {{ __('app.question_'.$question) }}
                        @svg('heroicon-m-plus', 'size-6 shrink-0 text-link transition-transform group-open:rotate-45', ['aria-hidden' => 'true'])
                    </summary>
                    <p class="max-w-prose pb-6 leading-relaxed text-muted">{{ trans_choice('app.answer_'.$question, $trialDays, ['count' => $trialDays]) }}</p>
                </details>
            @endforeach
        </div>
        @if ($whatsappUrl)
            <a href="{{ $whatsappUrl }}" target="_blank" rel="noopener noreferrer" class="btn btn-line mt-6">
                @svg('heroicon-o-chat-bubble-left-right', 'size-5', ['aria-hidden' => 'true'])
                {{ __('app.ask_on_whatsapp') }}
            </a>
        @endif
    </x-home.section>
</div>
