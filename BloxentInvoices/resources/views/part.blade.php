{{-- What is inside one part. $one the part, $f what is known about the bill, $px how wide it is. Tables turn their columns by hand, because the PDF writer does not. --}}
@php
    $size = ['small' => .85, 'normal' => 1, 'large' => 1.45, 'huge' => 2.7][$one['size']]; $filled = $one['fill'] !== 'none';
    $ink = $one['fill'] === 'accent' ? $f['on'] : ['ink' => '#16181d', 'soft' => '#555b66', 'accent' => $f['dark']][$one['ink']]; $quiet = $one['fill'] === 'accent' ? $f['on'] : '#555b66';
    $room = max(4, (int) (($px - ($filled ? 28 : 0)) / ($f['look']['text'] * $size * .6))); $t = fn ($text, float $of = 1): string => ($f['t'])((string) $text, max(3, (int) ($room * $of)));
    $cells = fn (array $all): string => implode('', $f['rtl'] && ! ($live ?? false) ? array_reverse($all) : $all); $end = 'text-align: '.($f['rtl'] && ! ($live ?? false) ? 'left' : 'right');
    $label = fn (string $key): string => '<p class="bxp-label" style="color: '.$quiet.'">'.$t(__('bxinvoices::t.'.$key)).'</p>';
    $rule = '#dfe2e7';
@endphp
<div style="font-size: {{ round($f['look']['text'] * $size, 2) }}px; color: {{ $ink }}; line-height: {{ $one['size'] === 'huge' ? 1.15 : 1.45 }}; {{ $one['bold'] ? 'font-weight: bold;' : '' }}">
@switch ($one['kind'])
    @case ('logo') @if ($f['logo'])<img src="{{ $f['logo'] }}" style="max-height: {{ $one['high'] }}px; max-width: {{ (int) $px }}px" alt="">@else<span style="font-size: {{ max(12, (int) ($one['high'] * .45)) }}px; font-weight: bold">{!! $t(config('app.name')) !!}</span>@endif @break
    @case ('shop') {!! $t(config('app.name')) !!} @break
    @case ('title') {!! $t($f['title']) !!} @break
    @case ('number') {!! $t($f['number']) !!} @break
    @case ('state') <span style="font-weight: bold; color: {{ $one['fill'] === 'accent' ? $f['on'] : $f['state'][1] }}">{!! $t(__('bxinvoices::t.'.$f['state'][0])) !!}</span> @break
    @case ('dates') <table>@foreach ($f['dates'] as $name => $value)<tr>{!! $cells(['<td style="padding: 1px 0; color: '.$quiet.'">'.$t($name, .5).'</td>', '<td style="padding: 1px 0; '.$end.'">'.$t($value, .6).'</td>']) !!}</tr>@endforeach</table> @break
    @case ('customer') {!! $label('to') !!}@foreach ($f['who'] as $i => $line)<p @if ($i === 0) style="font-weight: bold" @endif>{!! $t($line) !!}</p>@endforeach @break
    @case ('us') @if ($f['us'] !== '') {!! $label('from') !!}<p>{!! $t($f['us']) !!}</p> @elseif ($live ?? false) <p class="bxp-none">Your address stands in the settings of Paymenter, under invoices</p> @endif @break
    @case ('items')
        @php
            $head = $one['head']; $th = 'padding: '.($head ? '8px 10px' : ($one['stripes'] ? '0 10px 7px' : '0 0 7px')).'; color: '.($head ? $f['on'] : '#555b66').'; '.($head ? 'background: '.$f['look']['accent'] : 'border-bottom: 1px solid #16181d').'; font-size: .9em; '; $pad = $head || $one['stripes'] ? '9px 10px' : '9px 0';
        @endphp
        <table><thead><tr>{!! $cells(array_filter(['<th style="'.$th.'">'.$t(__('bxinvoices::t.what'), .5).'</th>', $one['many'] ? '<th style="width: 10%; '.$th.$end.'">'.$t(__('bxinvoices::t.many'), .15).'</th>' : null, $one['each'] ? '<th style="width: 18%; '.$th.$end.'">'.$t(__('bxinvoices::t.each'), .2).'</th>' : null, '<th style="width: 18%; '.$th.$end.'">'.$t(__('bxinvoices::t.sum'), .2).'</th>'])) !!}</tr></thead><tbody>
        @foreach ($f['items'] as $i => $item)
            @php $td = 'padding: '.$pad.'; border-bottom: 1px solid '.$rule.'; '.($one['stripes'] && $i % 2 ? 'background: #f3f4f6; ' : ''); $more = (string) $item->reference?->label; @endphp
            <tr>{!! $cells(array_filter(['<td style="'.$td.'">'.$t($item->description, .5).($more !== '' && $more !== $item->description ? '<br><span style="color: #555b66">'.$t($more, .5).'</span>' : '').(! $one['many'] && $item->quantity > 1 ? ' x '.(int) $item->quantity : '').'</td>', $one['many'] ? '<td style="'.$td.$end.'">'.(int) $item->quantity.'</td>' : null, $one['each'] ? '<td style="'.$td.$end.'">'.e((string) $item->formattedPrice).'</td>' : null, '<td style="'.$td.$end.'">'.e((string) $item->formattedTotal).'</td>'])) !!}</tr>
        @endforeach
        </tbody></table> @break
    @case ('sums') <table>@foreach ($f['sums'] as [$name, $much, $big])<tr>{!! $cells(['<td style="padding: 4px 0; '.($big ? 'font-weight: bold; font-size: 1.3em' : '').'">'.$t($name, .5).'</td>', '<td style="padding: 4px 0; '.$end.'; '.($big ? 'font-weight: bold; font-size: 1.3em' : '').'">'.e($much).'</td>']) !!}</tr>@endforeach</table> @break
    @case ('payments') @if ($f['payments']) {!! $label('payments') !!}<table>@foreach ($f['payments'] as [$day, $way, $much])<tr>{!! $cells(['<td style="padding: 3px 0; width: 34%">'.$t($day, .33).'</td>', '<td style="padding: 3px 0">'.$t($way, .33).'</td>', '<td style="padding: 3px 0; width: 24%; '.$end.'">'.e($much).'</td>']) !!}</tr>@endforeach</table> @elseif ($live ?? false) <p class="bxp-none">Nothing was paid yet</p> @endif @break
    @case ('text') @if (trim($one['text']) !== ''){!! $t(strtr($one['text'], $f['places'])) !!}@elseif ($live ?? false)<p class="bxp-none">Write something at the side</p>@endif @break
    @case ('words') @forelse ($f['words'] as $line)<p style="margin-bottom: 6px">{!! $t($line) !!}</p>@empty @if ($live ?? false)<p class="bxp-none">The words of the settings stand here</p>@endif @endforelse @break
    @case ('note') @if ($f['note']) {!! $t($f['note']) !!} @elseif ($live ?? false) <p class="bxp-none">If you write a note for a bill, it stands here</p> @endif @break
    @case ('code') <img src="{{ \Paymenter\Extensions\Others\BloxentInvoices\Own::code($f['link']) }}" style="width: {{ min($one['high'], (int) $px) }}px; height: {{ min($one['high'], (int) $px) }}px" alt=""> @break
    @case ('line') <div style="border-top: 1px solid {{ $one['ink'] === 'accent' ? $f['look']['accent'] : ($one['ink'] === 'soft' ? $rule : '#16181d') }}; height: 0; margin: 8px 0; font-size: 0; line-height: 0"></div> @break
    @case ('space') <div style="height: {{ $one['high'] }}px; font-size: 0; line-height: 0"></div> @break
    @case ('page') @if ($live ?? false)<p class="bxp-none">A new page begins here</p>@endif @break
@endswitch
</div>
