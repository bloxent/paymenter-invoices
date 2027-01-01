<?php

namespace Paymenter\Extensions\Others\BloxentInvoices;

use App\Models\Invoice;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Facades\Storage;
use Paymenter\Extensions\Others\BloxentInvoices\Models\Design;
use Paymenter\Extensions\Others\BloxentInvoices\Models\Note;
use Throwable;

/** An invoice on paper. */
class Paper
{
    public const array LAYOUTS = ['plain' => 'Plain: lots of white, large number', 'band' => 'Band: your colour across the top', 'side' => 'Side: people and dates in a coloured column', 'slip' => 'Slip: small, like a receipt'];

    /** @var array<string, mixed> */
    public static array $is = [];

    public static function of(Invoice $invoice, ?string $layout = null)
    {
        if (preg_match('/^own-(\d+)$/', (string) ($layout ?? self::$is['layout'] ?? ''), $m) && $design = Design::find((int) $m[1])) {
            return self::own($invoice, $design->only(['parts', 'look']));
        }
        $layout = isset(self::LAYOUTS[$layout ??= (string) (self::$is['layout'] ?? 'plain')]) ? $layout : 'plain';
        $invoice->loadMissing(['items.reference', 'items.invoice.currency', 'adjustmentNotes', 'transactions.gateway', 'currency', 'user']);
        $font = self::font();
        $before = app()->getLocale();
        if ($before === 'zh' && ! $font) {
            app()->setLocale('en'); // Words one can read instead of empty squares.
        }
        try {
            $rtl = in_array(app()->getLocale(), ['ar', 'fa', 'ur'], true);
            $accent = self::colour((string) (self::$is['accent'] ?? ''));
            $html = view('bxinvoices::paper', [
                'invoice' => $invoice, 'layout' => $layout, 'rtl' => $rtl, 'font' => $font, 'accent' => $accent, 'on' => self::light($accent) ? '#111317' : '#ffffff', 'dark' => self::light($accent) ? '#111317' : $accent,
                't' => fn (?string $text, int $width = 90): string => Script::html($text, $width, $rtl),
                'logo' => self::logo(), 'words' => array_map(fn ($one): string => trim((string) $one), array_intersect_key(self::$is, array_flip(['before', 'open', 'paid', 'foot']))),
                'note' => Note::where('invoice_id', $invoice->id)->value('public'),
            ])->render();
        } finally {
            app()->setLocale($before);
        }

        return self::pdf($html, $layout === 'slip' ? [0, 0, 300, 841.89] : 'a4');
    }

    private static function pdf(string $html, array|string $sheet)
    {
        return Pdf::loadHTML($html, 'UTF-8')->setPaper($sheet)->setOption('enable_font_subsetting', true)->setOption('defaultFont', 'DejaVu Sans')->setOption('isRemoteEnabled', false)->setOption('isPhpEnabled', false)->setOption('chroot', array_values(array_filter([base_path(), realpath(storage_path('app')) ?: null, realpath(public_path()) ?: null])));
    }

    /** Ours and those made here. @return array<string, string> */
    public static function layouts(): array
    {
        try {
            return self::LAYOUTS + Design::orderBy('id')->pluck('name', 'id')->mapWithKeys(fn (string $name, int $id): array => ["own-$id" => "Your own: $name"])->all();
        } catch (Throwable) {
            return self::LAYOUTS; // Before its table is there.
        }
    }

    /** @param array{parts: list<array>, look: array} $design */
    public static function own(Invoice $invoice, array $design)
    {
        $invoice->loadMissing(['items.reference', 'items.invoice.currency', 'adjustmentNotes', 'transactions.gateway', 'currency', 'user']);
        $before = app()->getLocale();
        $before === 'zh' && ! self::font() && app()->setLocale('en');
        try {
            $facts = self::facts($invoice, $design['look']);
            $html = view('bxinvoices::own', ['f' => $facts, 'rows' => Own::rows($design['parts'], (string) $invoice->status), 'font' => self::font(), 'foot' => trim((string) (self::$is['foot'] ?? ''))])->render();
        } finally {
            app()->setLocale($before);
        }

        return self::pdf($html, $design['look']['sheet']);
    }

    /** On the page of the editor the browser itself joins and orders the letters. */
    public static function facts(Invoice $invoice, array $look, bool $live = false): array
    {
        $rtl = ! $live && in_array(app()->getLocale(), ['ar', 'fa', 'ur'], true);

        return Own::facts($invoice, $look, $rtl, fn (?string $text, int $width = 90): string => $live ? nl2br(e(trim((string) $text)), false) : Script::html($text, $width, $rtl), array_map(fn ($one): string => trim((string) $one), self::$is), self::logo(), $invoice->id ? Note::where('invoice_id', $invoice->id)->value('public') : null);
    }

    private static function font(): ?string
    {
        $path = self::$is['font'] ?? null;
        foreach (['public', 'local'] as $disk) {
            if (is_string($path) && $path !== '' && str_ends_with(strtolower($path), '.ttf') && Storage::disk($disk)->exists($path)) {
                return realpath(Storage::disk($disk)->path($path)) ?: null;
            }
        }

        return null;
    }

    /** As data, so it is there wherever the files of the shop lie. */
    private static function logo(): ?string
    {
        $path = config('settings.logo');
        if (! is_string($path) || $path === '' || ! Storage::disk('public')->exists($path)) {
            return null;
        }
        $type = Storage::disk('public')->mimeType($path);

        return in_array($type, ['image/png', 'image/jpeg', 'image/gif', 'image/webp', 'image/svg+xml'], true) ? "data:$type;base64,".base64_encode(Storage::disk('public')->get($path)) : null;
    }

    /** #hex out of what the colour field gives. */
    public static function colour(string $colour): string
    {
        $colour = strtolower(trim($colour));
        if (preg_match('/^#([0-9a-f]{6})$/', $colour)) {
            return $colour;
        }
        if (preg_match('/^#([0-9a-f])([0-9a-f])([0-9a-f])$/', $colour, $m)) {
            return "#$m[1]$m[1]$m[2]$m[2]$m[3]$m[3]";
        }
        if (preg_match('/^hsl\((\d{1,3}(?:\.\d+)?)[, ]+(\d{1,3}(?:\.\d+)?)%[, ]+(\d{1,3}(?:\.\d+)?)%\)$/', $colour, $m)) {
            [$h, $s, $l] = [fmod((float) $m[1], 360) / 30, min(100, (float) $m[2]) / 100, min(100, (float) $m[3]) / 100];
            $part = function (int $n) use ($h, $s, $l): int {
                $k = fmod($n + $h, 12);

                return (int) round(255 * ($l - $s * min($l, 1 - $l) * max(-1, min($k - 3, 9 - $k, 1))));
            };

            return sprintf('#%02x%02x%02x', $part(0), $part(8), $part(4));
        }

        return '#1d4ed8';
    }

    /** Too light to be read on white. */
    public static function light(string $hex): bool
    {
        [$r, $g, $b] = array_map(fn (string $one): float => ($n = hexdec($one) / 255) <= 0.03928 ? $n / 12.92 : (($n + 0.055) / 1.055) ** 2.4, str_split(substr($hex, 1), 2));

        return 1.05 / (0.2126 * $r + 0.7152 * $g + 0.0722 * $b + 0.05) < 4.5;
    }
}
