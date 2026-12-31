<div class="bx bx-page" style="padding-block: 0 1.5rem">
    @include('bxinvoices::kit')
    @if ($note) <section class="bx-box bx-stack is-close"><h2 class="bx-head">{{ __('bxinvoices::t.note') }}</h2><p>{!! nl2br(e($note)) !!}</p></section> @endif
    @if (\Paymenter\Extensions\Others\BloxentInvoices\Livewire\Together::$on) <livewire:bxinvoices.together /> @endif
</div>
