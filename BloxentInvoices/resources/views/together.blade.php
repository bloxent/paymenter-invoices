<div>
    @if ($sum)
    <section class="bx-box bx-row is-apart">
        <div class="bx-stack is-close"><h2 class="bx-head">{{ __('bxinvoices::t.together', ['count' => $all->count(), 'sum' => "\u{2066}$sum\u{2069}"]) }}</h2><p class="bx-quiet">{{ __('bxinvoices::t.together_text') }}</p></div>
        <x-button.primary type="button" class="bx-fit" wire:click="join" wire:loading.attr="disabled">{{ __('bxinvoices::t.pay_one') }}</x-button.primary>
    </section>
    @endif
</div>
