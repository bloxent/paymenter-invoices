<?php

namespace Paymenter\Extensions\Others\BloxentInvoices;

use App\Attributes\ExtensionMeta;
use App\Classes\Extension\Extension;
use App\Events\Invoice\GeneratePdf;
use App\Helpers\ExtensionHelper;
use App\Models\Invoice;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Facades\View;
use Livewire\Livewire;
use Paymenter\Extensions\Others\BloxentInvoices\Livewire\Together;
use Paymenter\Extensions\Others\BloxentInvoices\Models\Note;
use Throwable;

#[ExtensionMeta(
    name: 'Invoices',
    description: 'Design your invoices on the sheet itself, or take one of four. Readable in Arabic too, several bills paid as one, notes, and lists for the bookkeeping.',
    version: '1.1.0',
    author: 'Bloxent by Zrzur',
    url: 'https://github.com/bloxent/paymenter-invoices',
    icon: 'data:image/svg+xml;base64,PHN2ZyB4bWxucz0iaHR0cDovL3d3dy53My5vcmcvMjAwMC9zdmciIHZpZXdCb3g9IjAgMCAxMjggMTI4IiBmaWxsPSJub25lIj48cGF0aCBkPSJNMjQgMTRIMTA0VjExMkw5MSAxMDJMNzcuNSAxMTJMNjQgMTAyTDUwLjUwMCAxMTJMMzcgMTAyTDI0IDExMloiIGZpbGw9IiM4RTg3RTAiIHN0cm9rZT0iIzhFODdFMCIgc3Ryb2tlLXdpZHRoPSI2IiBzdHJva2UtbGluZWpvaW49InJvdW5kIi8+PHJlY3QgeD0iMzgiIHk9IjMwIiB3aWR0aD0iMzQiIGhlaWdodD0iOCIgcng9IjQiIGZpbGw9IiNFQUU2RkMiLz48cmVjdCB4PSIzOCIgeT0iNDgiIHdpZHRoPSI1MiIgaGVpZ2h0PSI4IiByeD0iNCIgZmlsbD0iI0VBRTZGQyIvPjxyZWN0IHg9IjM4IiB5PSI3MCIgd2lkdGg9IjUyIiBoZWlnaHQ9IjE1IiByeD0iNy41IiBmaWxsPSIjRjJBQjYyIi8+PC9zdmc+',
)]
class BloxentInvoices extends Extension
{
    private const string PATH = 'extensions/Others/BloxentInvoices/database/migrations';

    public function getConfig($values = []): array
    {
        return [
            ['name' => 'layout', 'type' => 'select', 'label' => 'Design of the PDF', 'options' => Paper::layouts() + ['paymenter' => 'The one of Paymenter'], 'default' => 'plain', 'required' => true, 'description' => 'Put your own together under Invoices, Design of the bill.'],
            ['name' => 'accent', 'type' => 'color', 'label' => 'Colour', 'default' => '#1d4ed8', 'required' => false],
            ['name' => 'before', 'type' => 'textarea', 'label' => 'Words above the list', 'required' => false, 'placeholder' => 'Thank you for playing on our servers.'],
            ['name' => 'open', 'type' => 'textarea', 'label' => 'Words under a bill that is open', 'required' => false, 'placeholder' => 'Please pay within 14 days.'],
            ['name' => 'paid', 'type' => 'textarea', 'label' => 'Words under a bill that is paid', 'required' => false],
            ['name' => 'foot', 'type' => 'textarea', 'label' => 'At the foot of each page', 'required' => false, 'description' => 'What the law where you are asks for: company number, tax number, bank.'],
            ['name' => 'font', 'type' => 'file', 'label' => 'A font of your own (.ttf)', 'required' => false, 'accept' => ['font/ttf', 'font/sfnt', 'application/x-font-ttf', 'application/font-sfnt', 'application/octet-stream'], 'file_types' => ['font/ttf', 'font/sfnt', 'application/x-font-ttf', 'application/font-sfnt', 'application/octet-stream'], 'description' => 'Needed for Chinese: the font that comes with Paymenter has none of its signs.'],
            ['name' => 'together', 'type' => 'checkbox', 'label' => 'Customers may pay several bills as one', 'default' => true, 'required' => false],
        ];
    }

    public function boot(): void
    {
        View::addNamespace('bxinvoices', __DIR__.'/resources/views');
        Lang::addNamespace('bxinvoices', __DIR__.'/lang');
        Livewire::component('bxinvoices.together', Together::class);
        Paper::$is = collect(['layout', 'accent', 'before', 'open', 'paid', 'foot', 'font'])->mapWithKeys(fn (string $one): array => [$one => $this->config($one)])->all();
        Together::$on = (bool) ($this->config('together') ?? true);

        Event::listen(GeneratePdf::class, function (GeneratePdf $event): void {
            if (Paper::$is['layout'] === 'paymenter' || $event->hasPdf()) {
                return;
            }
            try {
                $event->setPdf(Paper::of($event->invoice));
            } catch (Throwable $e) {
                report($e); // Then the one of Paymenter: a plain bill is better than none.
            }
        });
        $foot = function (): ?array {
            if (! Auth::check() || ! request()->routeIs('invoices', 'invoices.show')) {
                return null;
            }
            $one = request()->route('invoice');
            $note = $one instanceof Invoice && $one->user_id === Auth::id() ? Note::where('invoice_id', $one->id)->value('public') : null;

            return $note || Together::$on ? ['view' => view('bxinvoices::foot', ['note' => $note, 'one' => $one instanceof Invoice ? $one->id : null]), 'priority' => -20] : null;
        };
        Event::listen('roost.foot', function () use ($foot): ?array {
            request()->attributes->set('bxinvoices.foot', true);

            return $foot();
        });
        Event::listen('footer', fn (): ?array => request()->attributes->has('bxinvoices.foot') ? null : $foot());
        Event::listen('permissions', fn (): array => ['admin.bxinvoices.use' => 'Join invoices, write notes on them, and download lists', 'admin.bxinvoices.design' => 'Change how invoices look']);
    }

    public function installed(): void
    {
        ExtensionHelper::runMigrations(self::PATH);
    }

    public function upgraded($old = null): void
    {
        ExtensionHelper::runMigrations(self::PATH);
    }

    public function uninstalled(): void
    {
        ExtensionHelper::rollbackMigrations(self::PATH);
    }
}
