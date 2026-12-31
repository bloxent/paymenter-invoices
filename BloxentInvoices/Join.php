<?php

namespace Paymenter\Extensions\Others\BloxentInvoices;

use App\Models\Invoice;
use App\Models\Service;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use DomainException;

/** Several open bills become one. The old ones are cancelled and say where they went; nothing is deleted. */
class Join
{
    /** Bills that can be joined: open, nothing paid or on its way, only for services that run already. @return Collection<int, Invoice> */
    public static function of(int $user, ?array $ids = null): Collection
    {
        return Invoice::where('user_id', $user)->where('status', Invoice::STATUS_PENDING)->when($ids !== null, fn ($q) => $q->whereKey($ids))->whereDoesntHave('transactions')->whereDoesntHave('adjustmentNotes')->whereHas('items')
            ->whereDoesntHave('items', fn ($q) => $q->where('reference_type', '!=', Service::class)->orWhereNull('reference_type'))
            ->with(['items.reference', 'currency'])->orderBy('due_at')->orderBy('id')->get()
            // A first order that is never paid is cancelled by Paymenter with its whole bill. It must not take others along.
            ->filter(fn (Invoice $one): bool => $one->items->every(fn ($item): bool => $item->reference && in_array($item->reference->status, [Service::STATUS_ACTIVE, Service::STATUS_SUSPENDED], true)))->values();
    }

    /** The largest number of them in one currency. */
    public static function best(int $user): Collection
    {
        return self::of($user)->groupBy('currency_code')->sortByDesc(fn (Collection $all): int => $all->count())->first() ?? collect();
    }

    /** @param list<int> $ids */
    public static function make(int $user, array $ids): Invoice
    {
        return DB::transaction(function () use ($user, $ids): Invoice {
            Invoice::whereKey($ids)->lockForUpdate()->get();
            $all = self::of($user, $ids);
            if ($all->count() < 2 || $all->count() !== count(array_unique($ids)) || $all->pluck('currency_code')->unique()->count() !== 1) {
                throw new DomainException('changed');
            }
            $new = new Invoice(['user_id' => $user, 'currency_code' => $all->first()->currency_code, 'status' => Invoice::STATUS_PENDING, 'due_at' => $all->first()->due_at]);
            $new->send_create_email = false; // They have had a letter for each of them.
            $new->save();
            foreach ($all->flatMap->items as $item) {
                $new->items()->create($item->only(['quantity', 'price', 'description', 'reference_id', 'reference_type']));
            }
            $new = $new->fresh();
            foreach ($all as $one) {
                $one->update(['status' => Invoice::STATUS_CANCELLED, 'cancellation_reason' => 'Paid together with others on invoice '.($new->number ?: "#$new->id").'.']);
            }

            return $new;
        });
    }
}
