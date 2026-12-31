<?php

namespace Paymenter\Extensions\Others\BloxentInvoices;

use App\Models\Invoice;
use Illuminate\Support\Carbon;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;
use ZipArchive;

/** What a bookkeeper asks for. */
class Books
{
    public const array COLUMNS = ['number', 'date', 'due', 'state', 'customer', 'email', 'country', 'currency', 'net', 'tax', 'tax_rate', 'adjusted', 'total', 'paid_on', 'paid_with', 'references'];

    public static function query(string $from, string $to, ?string $state)
    {
        return Invoice::whereBetween('created_at', [Carbon::parse($from)->startOfDay(), Carbon::parse($to)->endOfDay()])->when($state, fn ($q) => $q->where('status', $state), fn ($q) => $q->where('status', '!=', 'draft'))
            ->with(['items', 'currency', 'user.properties', 'transactions.gateway', 'adjustmentNotes', 'snapshot'])->orderBy('id');
    }

    public static function csv(string $from, string $to, ?string $state, string $between = ';'): StreamedResponse
    {
        return response()->streamDownload(function () use ($from, $to, $state, $between): void {
            $out = fopen('php://output', 'w');
            fwrite($out, "\u{FEFF}"); // So that table programs read the letters right.
            fputcsv($out, self::COLUMNS, $between, '"', '');
            self::query($from, $to, $state)->lazyById(200)->each(fn (Invoice $one) => fputcsv($out, array_map(self::safe(...), self::row($one)), $between, '"', ''));
            fclose($out);
        }, "invoices-$from-$to.csv", ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** @return list<string> */
    public static function row(Invoice $one): array
    {
        $price = $one->formattedItemsTotal;
        $paid = $one->transactions->filter(fn ($t): bool => ($t->status->value ?? $t->status) === 'succeeded');

        return [
            (string) ($one->number ?: "#$one->id"), $one->created_at->toDateString(), (string) $one->due_at?->toDateString(), $one->status, (string) $one->user_name, (string) $one->user?->email, (string) ($one->snapshot?->tax_country ?: $one->user?->properties->firstWhere('key', 'country')?->value), $one->currency_code,
            number_format($price->price - $price->tax, 2, '.', ''), number_format((float) $price->tax, 2, '.', ''), $price->tax > 0 ? (string) $one->tax->rate : '0', number_format((float) $one->total - $price->price, 2, '.', ''), number_format((float) $one->total, 2, '.', ''),
            (string) $paid->last()?->created_at?->toDateString(), $paid->map(fn ($t): string => $t->gateway?->name ?? 'credit or by hand')->unique()->implode(', '), $paid->pluck('transaction_id')->filter()->implode(', '),
        ];
    }

    /** A field that begins like a formula is one for table programs, and customers choose their names. */
    private static function safe(string $field): string
    {
        return preg_match('/^[=+@\t\r]|^-(?![\d.]+$)/', $field) ? "'$field" : $field;
    }

    /** @param iterable<Invoice> $all */
    public static function zip(iterable $all, string $name): BinaryFileResponse
    {
        $path = tempnam(sys_get_temp_dir(), 'bxi');
        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::OVERWRITE);
        foreach ($all as $one) {
            $zip->addFromString($one->id.'-'.$one->pdfDownloadFilename(), $one->pdf->output());
        }
        $zip->close();

        return response()->download($path, $name)->deleteFileAfterSend();
    }
}
