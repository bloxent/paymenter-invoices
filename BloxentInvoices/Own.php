<?php

namespace Paymenter\Extensions\Others\BloxentInvoices;

use App\Enums\InvoiceTransactionStatus;
use App\Models\Currency;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\InvoiceTransaction;
use App\Models\User;
use BaconQrCode\Common\ErrorCorrectionLevel;
use BaconQrCode\Encoder\Encoder;
use Illuminate\Support\Str;

/** A bill made of parts that stand beside and below each other. The same parts are drawn on the paper and in the editor. */
class Own
{
    public const array KINDS = [
        'logo' => 'Logo', 'shop' => 'Name of the shop', 'title' => 'The word Invoice', 'number' => 'Number', 'state' => 'Open or paid', 'dates' => 'Number and dates', 'customer' => 'Customer', 'us' => 'Your address',
        'items' => 'What was bought', 'sums' => 'Sums', 'payments' => 'Payments', 'text' => 'Your own words', 'words' => 'Words from the settings', 'note' => 'Note for this customer', 'code' => 'Code to scan', 'line' => 'Line', 'space' => 'Space', 'page' => 'New page',
    ];

    /** Twelve parts make a row. */
    public const array WIDTHS = [12 => 'Whole row', 9 => 'Three quarters', 8 => 'Two thirds', 6 => 'Half', 4 => 'A third', 3 => 'A quarter'];

    public const array SIZES = ['small' => 'Small', 'normal' => 'Normal', 'large' => 'Large', 'huge' => 'Very large'];

    public const array SIDES = ['start' => 'Beginning', 'middle' => 'Middle', 'end' => 'End'];

    public const array INKS = ['ink' => 'Dark', 'soft' => 'Grey', 'accent' => 'Your colour'];

    public const array FILLS = ['none' => 'None', 'soft' => 'Light grey', 'accent' => 'Your colour'];

    public const array WHEN = ['always' => 'On every bill', 'pending' => 'While it is open', 'paid' => 'When it is paid', 'cancelled' => 'When it is cancelled'];

    public const array EDGES = ['none' => 'None', 'top' => 'Along the top', 'side' => 'Along the side'];

    public const array MARGINS = ['narrow' => 'Narrow', 'normal' => 'Normal', 'wide' => 'Wide'];

    private const array ROOM = ['narrow' => 34, 'normal' => 54, 'wide' => 76];

    /** Width and height in the pixels of the PDF writer. */
    public const array SHEETS = ['a4' => [794, 1123], 'letter' => [816, 1056]];

    public const int MOST = 60;

    /** What can stand in your own words. */
    public const array PLACES = ['number', 'customer', 'email', 'total', 'left', 'due', 'date', 'shop', 'link'];

    public static function part(array $one): ?array
    {
        $kind = $one['kind'] ?? null;
        if (! is_string($kind) || ! isset(self::KINDS[$kind])) {
            return null;
        }
        $of = fn (string $key, array $all, string $or): string => is_string($one[$key] ?? null) && isset($all[$one[$key]]) ? $one[$key] : $or;
        $number = fn (string $key, int $or): int => is_numeric($one[$key] ?? null) ? (int) $one[$key] : $or;
        $whole = in_array($kind, ['items', 'page'], true);

        return [
            'key' => is_string($one['key'] ?? null) && preg_match('/^[a-z0-9]{6,20}$/', $one['key']) ? $one['key'] : Str::lower(Str::random(10)),
            'kind' => $kind,
            // A long list has to be able to go on over several pages: it stands alone in its row.
            'width' => $whole || ! isset(self::WIDTHS[$number('width', 12)]) ? 12 : $number('width', 12),
            'side' => $of('side', self::SIDES, 'start'), 'size' => $of('size', self::SIZES, 'normal'), 'bold' => (bool) ($one['bold'] ?? false), 'ink' => $of('ink', self::INKS, 'ink'), 'fill' => $whole ? 'none' : $of('fill', self::FILLS, 'none'), 'when' => $of('when', self::WHEN, 'always'),
            'text' => $kind === 'text' ? mb_substr(is_string($one['text'] ?? null) ? $one['text'] : '', 0, 2000) : '',
            'high' => max(4, min(300, $number('high', $kind === 'logo' ? 44 : ($kind === 'code' ? 90 : 24)))),
            'many' => (bool) ($one['many'] ?? true), 'each' => (bool) ($one['each'] ?? true), 'head' => (bool) ($one['head'] ?? false), 'stripes' => (bool) ($one['stripes'] ?? false),
        ];
    }

    /** @return list<array<string, mixed>> */
    public static function parts(array $all): array
    {
        $out = [];
        foreach (array_slice(array_values($all), 0, self::MOST) as $one) {
            $one = is_array($one) ? self::part($one) : null;
            if ($one) {
                isset($out[$one['key']]) && $one['key'] = Str::lower(Str::random(10));
                $out[$one['key']] = $one;
            }
        }

        return array_values($out);
    }

    public static function look(array $one): array
    {
        $of = fn (string $key, array $all, string $or): string => is_string($one[$key] ?? null) && isset($all[$one[$key]]) ? $one[$key] : $or;

        return ['accent' => Paper::colour(is_string($one['accent'] ?? null) ? $one['accent'] : ''), 'sheet' => $of('sheet', self::SHEETS, 'a4'), 'margin' => $of('margin', self::ROOM, 'normal'), 'edge' => $of('edge', self::EDGES, 'none'), 'text' => max(8, min(14, is_numeric($one['text'] ?? null) ? (int) $one['text'] : 11)), 'pages' => (bool) ($one['pages'] ?? false)];
    }

    /** Ways to begin. @return array<string, array{name: string, look: array, parts: list<array>}> */
    public static function starts(): array
    {
        $p = fn (string $kind, int $width = 12, array $more = []): array => $more + ['kind' => $kind, 'width' => $width];
        $end = ['side' => 'end'];

        return [
            'clear' => ['name' => 'Clear', 'look' => ['edge' => 'top'], 'parts' => [$p('logo', 6), $p('title', 6, $end + ['size' => 'huge', 'bold' => true]), $p('state', 12, $end), $p('space', 12, ['high' => 20]), $p('customer', 4), $p('us', 4), $p('dates', 4), $p('space'), $p('items'), $p('space', 12, ['high' => 10]), $p('text', 6, ['text' => "Thank you, {customer}.\nQuestions? Just answer this letter.", 'ink' => 'soft']), $p('sums', 6), $p('space'), $p('note'), $p('words')]],
            'letter' => ['name' => 'Letter', 'look' => ['margin' => 'wide'], 'parts' => [$p('logo', 12, ['side' => 'middle', 'high' => 56]), $p('us', 12, ['side' => 'middle', 'size' => 'small', 'ink' => 'soft']), $p('space', 12, ['high' => 36]), $p('customer', 6), $p('dates', 6), $p('space', 12, ['high' => 30]), $p('title', 12, ['size' => 'large', 'bold' => true]), $p('text', 12, ['text' => "Hello {customer},\n\nthis is your bill. Please pay {left} until {due}.", 'when' => 'pending']), $p('text', 12, ['text' => "Hello {customer},\n\nthank you, this bill is paid.", 'when' => 'paid']), $p('space', 12, ['high' => 14]), $p('items', 12, ['each' => false]), $p('sums'), $p('space'), $p('note'), $p('words')]],
            'scan' => ['name' => 'Scan and pay', 'look' => [], 'parts' => [$p('shop', 6, ['size' => 'large', 'bold' => true]), $p('number', 6, $end + ['size' => 'large']), $p('line'), $p('customer', 4), $p('us', 4), $p('dates', 4), $p('space'), $p('items', 12, ['head' => true, 'stripes' => true]), $p('space', 12, ['high' => 14]), $p('code', 3, ['when' => 'pending']), $p('text', 3, ['text' => "Scan the code to see and pay this bill.", 'size' => 'small', 'ink' => 'soft', 'when' => 'pending']), $p('sums', 6), $p('payments', 12, ['when' => 'paid']), $p('space'), $p('note'), $p('words')]],
            'strong' => ['name' => 'Strong', 'look' => ['margin' => 'narrow'], 'parts' => [$p('title', 8, ['size' => 'huge', 'bold' => true, 'fill' => 'accent']), $p('number', 4, $end + ['size' => 'large', 'fill' => 'accent']), $p('space'), $p('customer', 6, ['fill' => 'soft']), $p('dates', 6, ['fill' => 'soft']), $p('space'), $p('items', 12, ['stripes' => true]), $p('space', 12, ['high' => 12]), $p('us', 6, ['size' => 'small', 'ink' => 'soft']), $p('sums', 6, ['fill' => 'soft']), $p('space'), $p('note'), $p('words')]],
        ];
    }

    /** Parts side by side, until twelve are full. @return list<list<array>> */
    public static function rows(array $parts, string $state): array
    {
        $rows = $row = [];
        $full = 0;
        foreach ($parts as $one) {
            if ($one['when'] !== 'always' && $one['when'] !== $state) {
                continue;
            }
            if ($row && $full + $one['width'] > 12) {
                $rows[] = $row;
                [$row, $full] = [[], 0];
            }
            $row[] = $one;
            $full += $one['width'];
        }

        return $row ? [...$rows, $row] : $rows;
    }

    /** Everything a part may need to know about one bill. */
    public static function facts(Invoice $invoice, array $look, bool $rtl, callable $t, array $words, ?string $logo, ?string $note): array
    {
        $day = fn ($date): ?string => $date?->locale(app()->getLocale())->isoFormat('LL');
        $sum = $invoice->formattedItemsTotal;
        $done = $invoice->transactions->filter(fn ($one): bool => $one->status === InvoiceTransactionStatus::Succeeded);
        $number = (string) ($invoice->number ?: '#'.$invoice->id);
        $open = $invoice->status === Invoice::STATUS_PENDING;
        $is = $invoice->status === Invoice::STATUS_PAID;
        $sums = [];
        if ($sum->tax > 0) {
            $sums[] = [__('bxinvoices::t.net'), $sum->format($sum->price - $sum->tax), false];
            $sums[] = [$invoice->tax->name.' '.(float) $invoice->tax->rate.'%', $sum->format($sum->tax), false];
        }
        $adjust = $invoice->status === Invoice::STATUS_CANCELLED ? 0 : $invoice->total - $sum->price;
        abs($adjust) >= 0.005 && $sums[] = [__('bxinvoices::t.adjusted'), $sum->format($adjust), false];
        $total = $invoice->status === Invoice::STATUS_CANCELLED ? $sum->format($sum->price) : (string) $invoice->formattedTotal;
        $sums[] = [__('bxinvoices::t.total'), $total, true];
        $open && $done->isNotEmpty() && $sums[] = [__('bxinvoices::t.left'), (string) $invoice->formattedRemaining, true];
        $link = $invoice->id ? route('invoices.show', $invoice->id) : url('/invoices');

        return [
            'rtl' => $rtl, 't' => $t, 'look' => $look, 'logo' => $logo, 'room' => self::SHEETS[$look['sheet']][0] - 2 * self::ROOM[$look['margin']], 'margin' => self::ROOM[$look['margin']],
            'on' => Paper::light($look['accent']) ? '#111317' : '#ffffff', 'dark' => Paper::light($look['accent']) ? '#111317' : $look['accent'],
            'title' => __(! $invoice->number && config('settings.invoice_proforma', false) ? 'bxinvoices::t.proforma' : 'bxinvoices::t.invoice'), 'number' => $number,
            'state' => ['paid' => ['paid', '#157347'], 'pending' => ['open', '#9a4d00'], 'cancelled' => ['cancelled', '#b02a37']][$invoice->status] ?? ['draft', '#555b66'],
            'who' => array_values(array_filter([$invoice->user_name, ...array_values($invoice->user_properties ?? [])], fn ($one): bool => is_scalar($one) && trim((string) $one) !== '')), 'us' => trim((string) $invoice->bill_to),
            'dates' => array_filter([__('bxinvoices::t.number') => $number, __('bxinvoices::t.date') => $day($invoice->created_at), __('bxinvoices::t.due') => $open ? $day($invoice->due_at) : null, __('bxinvoices::t.paid_on') => $is ? $day($done->last()?->created_at) : null, __('bxinvoices::t.paid_with') => $is ? $done->map(fn ($one) => $one->gateway?->name)->filter()->unique()->implode(', ') : null]),
            'items' => $invoice->items, 'sums' => $sums, 'payments' => $done->map(fn ($one): array => [$day($one->created_at) ?? '', $one->gateway?->name ?? '', $sum->format($one->amount)])->values()->all(),
            'words' => array_filter([$words['before'] ?? '', $open ? ($words['open'] ?? '') : ($is ? ($words['paid'] ?? '') : (string) $invoice->cancellation_reason)]), 'note' => $note, 'link' => $link,
            'places' => ['{number}' => $number, '{customer}' => (string) $invoice->user_name, '{email}' => (string) $invoice->user?->email, '{total}' => $total, '{left}' => $open ? (string) $invoice->formattedRemaining : $sum->format(0), '{due}' => (string) $day($invoice->due_at), '{date}' => (string) $day($invoice->created_at), '{shop}' => (string) config('app.name'), '{link}' => $link],
        ];
    }

    /** The way to a bill as a picture, drawn here. Nobody else is asked for it. */
    public static function code(string $link): string
    {
        $matrix = Encoder::encode($link, ErrorCorrectionLevel::M())->getMatrix();
        [$wide, $dot] = [$matrix->getWidth(), 6];
        $picture = imagecreate(($wide + 2) * $dot, ($wide + 2) * $dot);
        imagecolorallocate($picture, 255, 255, 255);
        $black = imagecolorallocate($picture, 17, 19, 23);
        for ($y = 0; $y < $wide; $y++) {
            for ($x = 0; $x < $wide; $x++) {
                $matrix->get($x, $y) === 1 && imagefilledrectangle($picture, ($x + 1) * $dot, ($y + 1) * $dot, ($x + 2) * $dot - 1, ($y + 2) * $dot - 1, $black);
            }
        }
        ob_start();
        imagepng($picture);

        return 'data:image/png;base64,'.base64_encode((string) ob_get_clean());
    }

    /** A made-up bill to look at. It is never written down. */
    public static function sample(string $state = 'pending'): Invoice
    {
        $invoice = new Invoice(['number' => 'INV-1042', 'currency_code' => $code = (string) config('settings.default_currency'), 'status' => $state, 'due_at' => now()->addDays(7)]);
        $invoice->created_at = now();
        $currency = Currency::find($code) ?? Currency::first();
        $items = collect([['Game server Large', 1, 24], ['More memory, 4 GB', 2, 3.5], ['Backups every night', 1, 2]])->map(fn (array $one): InvoiceItem => (new InvoiceItem(['description' => $one[0], 'quantity' => $one[1], 'price' => $one[2]]))->setRelation('invoice', (new Invoice)->setRelation('currency', $currency))->setRelation('reference', null));
        $paid = new InvoiceTransaction(['amount' => 33, 'status' => InvoiceTransactionStatus::Succeeded]);
        $paid->created_at = now();

        return $invoice->setRelation('items', $items)->setRelation('currency', $currency)->setRelation('adjustmentNotes', collect())->setRelation('snapshot', null)->setRelation('transactions', $state === 'paid' ? collect([$paid->setRelation('gateway', null)]) : collect())
            ->setRelation('user', new User(['first_name' => 'Mia', 'last_name' => 'Berger', 'email' => 'mia.berger@example.com']));
    }
}
