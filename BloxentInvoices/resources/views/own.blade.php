{{-- A design of one's own on paper. --}}
@use('Paymenter\Extensions\Others\BloxentInvoices\Own')
@php $start = $f['rtl'] ? 'right' : 'left'; $far = $f['rtl'] ? 'left' : 'right'; $m = $f['margin']; $turn = ['start' => $start, 'middle' => 'center', 'end' => $far]; @endphp
<!DOCTYPE html>
<html><head><meta charset="UTF-8"><title>{{ $f['title'] }} {{ $f['number'] }}</title>
<style>
@if ($font) @font-face { font-family: 'own'; src: url('{{ $font }}') format('truetype'); font-weight: normal; } @font-face { font-family: 'own'; src: url('{{ $font }}') format('truetype'); font-weight: bold; } @endif
@page { margin: {{ $m }}px {{ $m }}px 90px; }
body { font-family: {{ $font ? "'own', " : '' }}'DejaVu Sans', sans-serif; margin: 0; text-align: {{ $start }}; } table { width: 100%; border-collapse: collapse; } td, th { vertical-align: top; padding: 0; text-align: {{ $start }}; font-weight: inherit; } p { margin: 0; } .bxp-label { font-size: .85em; }
.foot { position: fixed; bottom: -62px; left: 0; right: 0; color: #555b66; font-size: 8px; line-height: 1.45; } .count:after { content: counter(page); }
.edge { position: fixed; background: {{ $f['look']['accent'] }}; {{ $f['look']['edge'] === 'top' ? "top: -{$m}px; left: -{$m}px; right: -{$m}px; height: 12px;" : "top: -{$m}px; bottom: -90px; $start: -{$m}px; width: 12px;" }} }
</style></head><body>
@if ($f['look']['edge'] !== 'none') <div class="edge"></div> @endif
<div class="foot">{!! ($f['t'])($foot, 125) !!}@if ($f['look']['pages'])<div class="count" style="text-align: {{ $far }}"></div>@endif</div>
@foreach ($rows as $row)
    @if ($row[0]['kind'] === 'page') <div style="page-break-before: always"></div> @continue @endif
    @if (count($row) === 1 && $row[0]['width'] === 12)
        @php $one = $row[0]; @endphp
        <div style="text-align: {{ $turn[$one['side']] }}; {{ $one['fill'] === 'none' ? '' : 'padding: 14px; background: '.($one['fill'] === 'accent' ? $f['look']['accent'] : '#f3f4f6') }}">@include('bxinvoices::part', ['one' => $one, 'px' => $f['room']])</div>
    @else
        @php $used = array_sum(array_column($row, 'width')); $all = []; foreach ($row as $i => $one) { $gap = $i < count($row) - 1 && $one['fill'] === 'none' ? 14 : 0; $px = $f['room'] * $one['width'] / 12; $all[] = '<td style="width: '.round($one['width'] / 12 * 100, 3).'%; text-align: '.$turn[$one['side']].'; '.($one['fill'] === 'none' ? "padding-$far: {$gap}px" : 'padding: 14px; background: '.($one['fill'] === 'accent' ? $f['look']['accent'] : '#f3f4f6')).'">'.view('bxinvoices::part', ['one' => $one, 'px' => $px - $gap, 'f' => $f])->render().'</td>'; } if ($used < 12) { $all[] = '<td style="width: '.round((12 - $used) / 12 * 100, 3).'%"></td>'; } @endphp
        <table style="table-layout: fixed"><tr>{!! implode('', $f['rtl'] ? array_reverse($all) : $all) !!}</tr></table>
    @endif
@endforeach
</body></html>
