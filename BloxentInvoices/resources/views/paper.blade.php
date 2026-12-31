{{-- One bill. The PDF writer knows tables and fixed places, nothing newer. What reads from the right is turned here by hand: $t joins and orders the letters, $cells turns the columns. --}}
@use('App\Classes\Price')
@php
    $start = $rtl ? 'right' : 'left'; $end = $rtl ? 'left' : 'right';
    $cells = fn (array $all) => implode('', $rtl ? array_reverse($all) : $all);
    $proforma = ! $invoice->number && config('settings.invoice_proforma', false);
    $title = __($proforma ? 'bxinvoices::t.proforma' : 'bxinvoices::t.invoice'); $number = $invoice->number ?: '#'.$invoice->id;
    $day = fn ($date) => $date?->locale(app()->getLocale())->isoFormat('LL');
    $sum = $invoice->formattedItemsTotal; $adjust = $invoice->status === 'cancelled' ? 0 : $invoice->total - $sum->price;
    $paid = $invoice->transactions->filter(fn ($one) => ($one->status->value ?? $one->status) === 'succeeded');
    $state = ['paid' => ['paid', '#157347'], 'pending' => ['open', '#9a4d00'], 'cancelled' => ['cancelled', '#b02a37']][$invoice->status] ?? ['draft', '#555b66'];
    $who = array_filter([$invoice->user_name, ...array_values($invoice->user_properties ?? [])], fn ($one) => is_scalar($one) && trim((string) $one) !== '');
    $facts = array_filter([__('bxinvoices::t.number') => $number, __('bxinvoices::t.date') => $day($invoice->created_at), __('bxinvoices::t.due') => $invoice->status === 'pending' ? $day($invoice->due_at) : null, __('bxinvoices::t.paid_on') => $invoice->status === 'paid' ? $day($paid->last()?->created_at) : null, __('bxinvoices::t.paid_with') => $invoice->status === 'paid' ? $paid->map(fn ($one) => $one->gateway?->name)->filter()->unique()->implode(', ') : null]);
    $slip = $layout === 'slip'; $side = $layout === 'side'; $band = $layout === 'band'; $wide = $slip ? 24 : ($side ? 34 : 48);
@endphp
<!DOCTYPE html>
<html><head><meta charset="UTF-8"><title>{{ $title }} {{ $number }}</title>
<style>
@if ($font) @font-face { font-family: 'own'; src: url('{{ $font }}') format('truetype'); font-weight: normal; } @font-face { font-family: 'own'; src: url('{{ $font }}') format('truetype'); font-weight: bold; } @endif
@page { margin: {{ $slip ? '20px 18px 70px' : ($band ? '0 0 90px' : ($side ? '46px 46px 90px 236px' : '54px 54px 90px')) }}; }
body { font-family: {{ $font ? "'own', " : '' }}'DejaVu Sans', sans-serif; font-size: {{ $slip ? '8.5px' : '10.5px' }}; line-height: 1.45; color: #16181d; text-align: {{ $start }}; margin: 0; }
table { width: 100%; border-collapse: collapse; } td, th { vertical-align: top; padding: 0; text-align: {{ $start }}; font-weight: normal; }
.end { text-align: {{ $end }}; } .quiet { color: #555b66; } .name { font-size: {{ $slip ? '12px' : '15px' }}; font-weight: bold; } .label { color: #555b66; font-size: .85em; } .strong { font-weight: bold; }
.title { font-size: {{ $slip ? '15px' : '30px' }}; font-weight: bold; line-height: 1.15; }
.items { margin-top: {{ $slip ? '12px' : '26px' }}; } .items th { color: #555b66; font-size: .85em; padding: 0 0 7px; border-bottom: 1px solid #16181d; } .items td { padding: {{ $slip ? '6px 0' : '10px 0' }}; border-bottom: 1px solid #dfe2e7; } .items .gap { padding-{{ $end }}: 14px; }
.sums { margin-top: 12px; } .sums td { padding: 4px 0; } .sums .total td { font-size: {{ $slip ? '12px' : '15px' }}; font-weight: bold; padding-top: 9px; }
.words { margin-top: {{ $slip ? '12px' : '24px' }}; }
.foot { position: fixed; bottom: {{ $slip ? '-52px' : '-62px' }}; {{ $band ? 'left: 54px; right: 54px;' : 'left: 0; right: 0;' }} color: #555b66; font-size: {{ $slip ? '7px' : '8px' }}; }
.band { background: {{ $accent }}; color: {{ $on }}; padding: 40px 54px 34px; } .band .quiet, .band .label { color: {{ $on }}; } .in { padding: 28px 54px 0; }
.side { position: fixed; top: -46px; left: -236px; width: 142px; height: 1123px; padding: 46px 26px 0; background: {{ $accent }}; color: {{ $on }}; } .side .quiet, .side .label { color: {{ $on }}; } .side p { margin: 0 0 14px; } .side p.label { margin: 0; }
p { margin: 0; }
</style></head><body>
@if (($words['foot'] ?? '') !== '') <div class="foot">{!! $t($words['foot'], $slip ? 60 : 125) !!}</div> @endif

@php
    ob_start(); @endphp @if ($logo) <img src="{{ $logo }}" style="max-height: {{ $slip ? 24 : 40 }}px; max-width: {{ $side ? 130 : 200 }}px" alt=""> @else <p class="name">{!! $t(config('app.name'), $side ? 14 : 30) !!}</p> @endif @php $mark = ob_get_clean();
    $people = '<p class="label">'.$t(__('bxinvoices::t.to')).'</p><p>'.implode('<br>', array_map(fn ($one, $at) => $at === 0 ? '<span class="strong">'.$t((string) $one, $side ? 18 : 40).'</span>' : $t((string) $one, $side ? 18 : 40), array_values($who), array_keys(array_values($who)))).'</p>';
    $us = trim((string) $invoice->bill_to) !== '' ? '<p class="label">'.$t(__('bxinvoices::t.from')).'</p><p>'.$t((string) $invoice->bill_to, $side ? 18 : 40).'</p>' : '';
    $dates = fn (bool $stack) => $stack ? implode('', array_map(fn ($k, $v) => '<p><span class="label">'.$t($k).'</span><br>'.$t($v, 20).'</p>', array_keys($facts), $facts)) : '<table>'.implode('', array_map(fn ($k, $v) => '<tr>'.$cells(['<td class="label" style="padding: 1px 0">'.$t($k).'</td>', '<td class="end" style="padding: 1px 0">'.$t($v, 30).'</td>']).'</tr>', array_keys($facts), $facts)).'</table>';
    $status = '<span class="strong" style="color: '.$state[1].'">'.$t(__('bxinvoices::t.'.$state[0])).'</span>';
@endphp

@if ($side)
    <div class="side">{!! $mark !!}<div style="height: 26px"></div>{!! $dates(true) !!}<div style="height: 12px"></div>{!! $people !!}{!! $us !!}</div>
    <p class="title">{!! $t($title) !!}</p><p style="margin-top: 4px">{!! $status !!}</p>
@elseif ($band)
    <div class="band"><table><tr>{!! $cells(["<td>$mark</td>", '<td class="end"><p class="title">'.$t($title).'</p><p>'.$t($number).'</p></td>']) !!}</tr></table></div><div class="in">
    <table><tr>{!! $cells(['<td style="width: 34%">'.$people.'</td>', '<td style="width: 33%">'.$us.'</td>', '<td style="width: 33%">'.$dates(false).'<p class="end" style="margin-top: 6px">'.$status.'</p></td>']) !!}</tr></table>
@elseif ($slip)
    {!! $mark !!}<p class="title" style="margin-top: 12px">{!! $t($title) !!}</p><p style="margin-bottom: 8px">{!! $status !!}</p>{!! $dates(false) !!}<div style="height: 10px"></div>{!! $people !!}<div style="height: 8px"></div>{!! $us !!}
@else
    <table><tr>{!! $cells(["<td>$mark</td>", '<td class="end"><p class="title" style="color: '.$dark.'">'.$t($title).'</p><p>'.$status.'</p></td>']) !!}</tr></table><div style="height: 34px"></div>
    <table><tr>{!! $cells(['<td style="width: 34%">'.$people.'</td>', '<td style="width: 33%">'.$us.'</td>', '<td style="width: 33%">'.$dates(false).'</td>']) !!}</tr></table>
@endif

@if (($words['before'] ?? '') !== '') <div class="words">{!! $t($words['before'], $slip ? 48 : ($side ? 62 : 90)) !!}</div> @endif

<table class="items"><thead><tr>{!! $cells(array_filter(['<th class="gap">'.$t(__('bxinvoices::t.what')).'</th>', '<th class="end gap" style="width: 9%">'.$t(__($slip ? 'bxinvoices::t.x' : 'bxinvoices::t.many')).'</th>', $slip ? null : '<th class="end gap" style="width: 18%">'.$t(__('bxinvoices::t.each')).'</th>', '<th class="end" style="width: '.($slip ? 24 : 18).'%">'.$t(__('bxinvoices::t.sum')).'</th>'])) !!}</tr></thead><tbody>
@foreach ($invoice->items as $item)
    @php $label = $item->reference?->label; @endphp
    <tr>{!! $cells(array_filter(['<td class="gap">'.$t($item->description, $wide).($label && $label !== $item->description ? '<br><span class="quiet">'.$t((string) $label, $wide).'</span>' : '').'</td>', '<td class="end gap">'.$item->quantity.'</td>', $slip ? null : '<td class="end gap">'.e((string) $item->formattedPrice).'</td>', '<td class="end">'.e((string) $item->formattedTotal).'</td>'])) !!}</tr>
@endforeach
</tbody></table>

@php
    $rows = [];
    if ($sum->tax > 0) { $rows[] = [__('bxinvoices::t.net'), $sum->format($sum->price - $sum->tax), false]; $rows[] = [$invoice->tax->name.' '.(float) $invoice->tax->rate.'%', $sum->format($sum->tax), false]; }
    if (abs($adjust) >= 0.005) { $rows[] = [__('bxinvoices::t.adjusted'), $sum->format($adjust), false]; }
    $rows[] = [__('bxinvoices::t.total'), $invoice->status === 'cancelled' ? $sum->format($sum->price) : (string) $invoice->formattedTotal, true];
    if ($invoice->status === 'pending' && $paid->isNotEmpty()) { $rows[] = [__('bxinvoices::t.left'), (string) $invoice->formattedRemaining, true]; }
@endphp
<table class="sums">@foreach ($rows as [$name, $amount, $big]) <tr class="{{ $big ? 'total' : '' }}">{!! $cells($slip ? ['<td>'.$t($name, 30).'</td>', '<td class="end">'.e($amount).'</td>'] : ['<td style="width: 52%"></td>', '<td>'.$t($name, 34).'</td>', '<td class="end">'.e($amount).'</td>']) !!}</tr> @endforeach</table>

@foreach (array_filter([$note, $invoice->status === 'paid' ? ($words['paid'] ?? '') : ($invoice->status === 'pending' ? ($words['open'] ?? '') : (string) $invoice->cancellation_reason)]) as $one) <div class="words">{!! $t($one, $slip ? 48 : ($side ? 62 : 90)) !!}</div> @endforeach
@if ($band) </div> @endif
</body></html>
