<?php

namespace Paymenter\Extensions\Others\BloxentInvoices\Livewire;

use App\Livewire\Component;
use Illuminate\Support\Facades\Auth;
use Paymenter\Extensions\Others\BloxentInvoices\Join;
use DomainException;

/** "You have three open bills. Pay them as one." */
class Together extends Component
{
    public static bool $on = true;

    public function join()
    {
        abort_unless(self::$on && Auth::check(), 403);
        try {
            return $this->redirect(route('invoices.show', [Join::make(Auth::id(), Join::best(Auth::id())->modelKeys()), 'pay' => true]), true);
        } catch (DomainException) {
            $this->notify(__('bxinvoices::t.changed'), 'error');
        }
    }

    public function render()
    {
        $all = self::$on && Auth::check() ? Join::best(Auth::id()) : collect();

        return view('bxinvoices::together', ['all' => $all, 'sum' => $all->count() > 1 ? new \App\Classes\Price(['price' => $all->sum(fn ($one) => $one->total), 'currency' => $all->first()->currency]) : null]);
    }
}
