<?php

namespace Paymenter\Extensions\Others\BloxentInvoices\Admin\Resources\BillResource\Pages;

use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Paymenter\Extensions\Others\BloxentInvoices\Admin\Resources\BillResource;
use Paymenter\Extensions\Others\BloxentInvoices\Books;

class ListBills extends ListRecords
{
    /** More would take longer than a page may take. */
    private const int MOST = 300;

    protected static string $resource = BillResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('books')->label('For the bookkeeping')->icon('ri-download-line')->schema([
                DatePicker::make('from')->required()->default(fn () => now()->subMonthNoOverflow()->startOfMonth()),
                DatePicker::make('to')->required()->afterOrEqual('from')->default(fn () => now()->subMonthNoOverflow()->endOfMonth()),
                Select::make('state')->options(['paid' => 'Paid', 'pending' => 'Open', 'cancelled' => 'Cancelled'])->placeholder('All'),
                Select::make('as')->options([';' => 'A list, for programs in Europe (;)', ',' => 'A list, with commas', 'zip' => 'All PDFs in one file'])->default(';')->required()->selectablePlaceholder(false),
            ])->action(function (array $data) {
                [$from, $to] = [substr($data['from'], 0, 10), substr($data['to'], 0, 10)];
                if ($data['as'] !== 'zip') {
                    return Books::csv($from, $to, $data['state'] ?? null, $data['as']);
                }
                $count = Books::query($from, $to, $data['state'] ?? null)->count();
                if (! $count || $count > self::MOST) {
                    Notification::make()->title($count ? "$count bills are too many at once, take a shorter time (".self::MOST.' at most)' : 'No bills in this time')->warning()->send();

                    return null;
                }

                return Books::zip(Books::query($from, $to, $data['state'] ?? null)->get(), "invoices-$from-$to.zip");
            }),
        ];
    }
}
