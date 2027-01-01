@use('Paymenter\Extensions\Others\BloxentInvoices\Own')
@php
    [$wide, $high] = Own::SHEETS[$look['sheet']]; $turn = ['start' => 'left', 'middle' => 'center', 'end' => 'right'];
    $pick = fn (string $model, string $label, array $all): string => '<label class="bxd-field"><span>'.e($label).'</span><select class="bxd-in" wire:model.live="'.$model.'">'.implode('', array_map(fn ($k, $v) => '<option value="'.e((string) $k).'">'.e($v).'</option>', array_keys($all), $all)).'</select></label>';
    $ends = []; $full = 0; foreach ($parts as $i => $p) { $full = $full + $p['width'] > 12 ? $p['width'] : $full + $p['width']; $ends[$p['key']] = $full === 12 || $full + ($parts[$i + 1]['width'] ?? 12) > 12; }
    $tick = fn (string $model, string $label): string => '<label class="bxd-tick"><input type="checkbox" wire:model.live="'.$model.'"><span>'.e($label).'</span></label>';
@endphp
<x-filament-panels::page>
<style>
.bxd { --ink: var(--gray-950); --soft: var(--gray-600); --box: #fff; --line: var(--gray-200); --low: var(--gray-100); --go: var(--primary-600); display: grid; gap: 1rem; color: var(--ink); min-width: 0; } .dark .bxd { --ink: #fff; --soft: var(--gray-400); --box: var(--gray-900); --line: var(--gray-800); --low: var(--gray-800); --go: var(--primary-400); }
.bxd-bar { display: flex; flex-wrap: wrap; gap: .4rem; align-items: center; } .bxd-key { padding: .45rem .8rem; border-radius: .5rem; font-size: .875rem; font-weight: 600; border: 1px solid var(--line); background: var(--box); color: var(--ink); cursor: pointer; } .bxd-key:hover { background: var(--low); } .bxd-key[aria-pressed=true] { border-color: var(--go); box-shadow: inset 0 0 0 1px var(--go); } .bxd-key:disabled { opacity: .45; cursor: default; } .bxd :is(button, select, input, textarea, [tabindex]):focus-visible { outline: 2px solid var(--go); outline-offset: 2px; }
.bxd-two { display: grid; gap: 1rem; align-items: start; min-width: 0; } @media (min-width: 64rem) { .bxd-two { grid-template-columns: minmax(0, 1fr) 19rem; } .bxd-side { position: sticky; top: 5rem; } }
.bxd-box { background: var(--box); border: 1px solid var(--line); border-radius: .75rem; padding: 1.1rem; min-width: 0; } .bxd-box h2 { font-weight: 600; font-size: 1rem; } .bxd-side { display: grid; gap: 1rem; } .bxd-form { display: grid; gap: .8rem; margin-top: .9rem; } .bxd-field { display: grid; gap: .3rem; font-size: .8125rem; color: var(--soft); } .bxd-in { width: 100%; border-radius: .5rem; border: 1px solid var(--line); background: var(--low); color: var(--ink); padding: .45rem .6rem; font-size: .875rem; } .bxd-in option { background: var(--box); color: var(--ink); } input.bxd-in[type=color] { height: 2.4rem; padding: .25rem; } .bxd-tick { display: flex; gap: .6rem; align-items: center; font-size: .875rem; } .bxd-tick input { accent-color: var(--go); width: 1.05rem; height: 1.05rem; border-radius: .25rem; } .bxd-soft { color: var(--soft); font-size: .8125rem; line-height: 1.45; }
.bxd-room { overflow: hidden; min-width: 0; } .bxd-sheet { position: relative; background: #fff; border-radius: .5rem; transform-origin: 0 0; box-sizing: border-box; font-family: 'DejaVu Sans', Verdana, sans-serif; text-align: left; line-height: 1.45; color: #16181d; }
.bxd-parts { display: flex; flex-wrap: wrap; align-items: stretch; min-height: 20rem; } .bxd-part { box-sizing: border-box; min-width: 0; overflow-wrap: anywhere; cursor: grab; position: relative; border-radius: 4px; } .bxd-part:hover { box-shadow: 0 0 0 1px #8e87e0; } .bxd-part.is-on { box-shadow: 0 0 0 2px var(--go); z-index: 1; } .bxd-part.is-off { opacity: .35; } .bxd-sheet table { width: 100%; border-collapse: collapse; } .bxd-sheet :is(td, th) { vertical-align: top; text-align: left; font-weight: inherit; } .bxd-sheet p { margin: 0; } .bxd-sheet img { display: inline-block; max-width: 100%; } .bxp-label { font-size: .85em; } .bxp-none { color: #6b7280; font-size: 10px; border: 1px dashed #c3c7cf; border-radius: 4px; padding: 4px 7px; }
.bxd-edge { position: absolute; } .bxd-foot { position: absolute; bottom: 28px; font-size: 8px; color: #555b66; }
</style>
<div class="bxd">
    <div class="bxd-bar" role="group" aria-label="Designs">
        @foreach ($designs as $key => $word)<button type="button" class="bxd-key" wire:key="d-{{ $key }}" wire:click="open({{ $key }})" @if ($changed) wire:confirm="What you have changed is not saved. Leave it?" @endif aria-pressed="{{ $id === $key ? 'true' : 'false' }}">{{ $word }}@if ($used === $key) <span class="bxd-soft">in use</span>@endif</button>@endforeach
        <span class="bxd-soft">New from</span>@foreach (Own::starts() as $key => $start)<button type="button" class="bxd-key" wire:key="n-{{ $key }}" wire:click="begin('{{ $key }}')" @if ($changed && $was) wire:confirm="What you have changed is not saved. Leave it?" @endif>{{ $start['name'] }}</button>@endforeach
    </div>
    <div class="bxd-two">
        <div class="bxd-side" style="position: static">
            <div class="bxd-bar"><button type="button" class="bxd-key" wire:click="back" @disabled(! $was)>One step back</button>@foreach (['pending' => 'Open', 'paid' => 'Paid', 'cancelled' => 'Cancelled'] as $key => $word)<button type="button" class="bxd-key" wire:key="s-{{ $key }}" wire:click="$set('state', '{{ $key }}')" aria-pressed="{{ $state === $key ? 'true' : 'false' }}">{{ $word }}</button>@endforeach<span class="bxd-soft">Press a part to change it. Pull it to another place.</span></div>
            <div class="bxd-room" x-data="{ fit() { const to = Math.min(1, $el.clientWidth / {{ $wide }}), s = $refs.sheet; s.style.transform = `scale(${to})`; $el.style.height = s.offsetHeight * to + 'px'; } }" x-init="$nextTick(() => fit()); new ResizeObserver(() => fit()).observe($el); new ResizeObserver(() => fit()).observe($refs.sheet)" wire:key="room-{{ $look['sheet'] }}">
                <div class="bxd-sheet" x-ref="sheet" wire:ignore.self style="width: {{ $wide }}px; min-height: {{ $high }}px; padding: {{ $f['margin'] }}px {{ $f['margin'] }}px 90px">
                    @if ($look['edge'] !== 'none') <div class="bxd-edge" style="background: {{ $look['accent'] }}; top: 0; left: 0; {{ $look['edge'] === 'top' ? 'right: 0; height: 12px' : 'bottom: 0; width: 12px' }}"></div> @endif
                    <div class="bxd-parts" style="margin: 0" x-sortable x-on:end.stop="$wire.sort($event.target.sortable.toArray())">
                        @foreach ($parts as $part)
                        <div x-sortable-item="{{ $part['key'] }}" x-sortable-handle wire:key="p-{{ $part['key'] }}" role="button" tabindex="0" aria-label="{{ Own::KINDS[$part['kind']] }}" aria-pressed="{{ $picked === $part['key'] ? 'true' : 'false' }}" wire:click="pick('{{ $part['key'] }}')" x-on:keydown.enter.self="$wire.pick('{{ $part['key'] }}')"
                            @class(['bxd-part', 'is-on' => $picked === $part['key'], 'is-off' => ! in_array($part['when'], ['always', $state], true)])
                            style="width: {{ round($part['width'] / 12 * 100, 3) }}%; text-align: {{ $turn[$part['side']] }}; {{ $part['fill'] === 'none' ? ($ends[$part['key']] ? '' : 'padding-right: 14px') : 'padding: 14px; border-radius: 0; background: '.($part['fill'] === 'accent' ? $look['accent'] : '#f3f4f6') }}">@include('bxinvoices::part', ['one' => $part, 'px' => $f['room'] * $part['width'] / 12 - 14, 'live' => true])</div>
                        @endforeach
                    </div>
                    <div class="bxd-foot" style="left: {{ $f['margin'] }}px; right: {{ $f['margin'] }}px">{!! nl2br(e($foot = (string) (\Paymenter\Extensions\Others\BloxentInvoices\Paper::$is['foot'] ?? ''))) !!}@if ($look['pages'])<div style="text-align: right">1</div>@endif</div>
                </div>
            </div>
        </div>
        <div class="bxd-side">
            @if ($one)
            <section class="bxd-box" wire:key="one-{{ $one['key'] }}"><h2>{{ Own::KINDS[$one['kind']] }}</h2>
                <div class="bxd-form">
                    <div class="bxd-bar"><button type="button" class="bxd-key" wire:click="shift('{{ $one['key'] }}', -1)">Up</button><button type="button" class="bxd-key" wire:click="shift('{{ $one['key'] }}', 1)">Down</button><button type="button" class="bxd-key" wire:click="twice('{{ $one['key'] }}')">Copy</button><button type="button" class="bxd-key" wire:click="drop('{{ $one['key'] }}')">Remove</button></div>
                    @if ($one['kind'] === 'text')
                    <label class="bxd-field"><span>Words</span><textarea class="bxd-in" rows="5" maxlength="2000" wire:model.live.debounce.500ms="parts.{{ $at }}.text"></textarea></label>
                    <p class="bxd-soft">Filled in by itself: @foreach (Own::PLACES as $place)<code>{{ '{'.$place.'}' }}</code> @endforeach</p>
                    @endif
                    @if (! in_array($one['kind'], ['items', 'page'], true)) {!! $pick("parts.$at.width", 'How wide', Own::WIDTHS) !!} @endif
                    @if (! in_array($one['kind'], ['items', 'page', 'line', 'space', 'dates', 'sums', 'payments'], true)) {!! $pick("parts.$at.side", 'Where it stands', Own::SIDES) !!} @endif
                    @if (! in_array($one['kind'], ['page', 'line', 'space', 'logo', 'code'], true)) {!! $pick("parts.$at.size", 'Size of the letters', Own::SIZES) !!} @endif
                    @if (! in_array($one['kind'], ['page', 'space', 'logo', 'code', 'state', 'items'], true)) {!! $pick("parts.$at.ink", 'Colour', Own::INKS) !!} @endif
                    @if (! in_array($one['kind'], ['page', 'space', 'items', 'line'], true)) {!! $pick("parts.$at.fill", 'Ground', Own::FILLS) !!} @endif
                    @if (in_array($one['kind'], ['space', 'logo', 'code'], true)) <label class="bxd-field"><span>How high</span><input class="bxd-in" type="number" min="4" max="300" wire:model.live.debounce.400ms="parts.{{ $at }}.high"></label> @endif
                    @if (in_array($one['kind'], ['text', 'shop', 'title', 'number', 'customer', 'us', 'words', 'note', 'dates'], true)) {!! $tick("parts.$at.bold", 'Strong letters') !!} @endif
                    @if ($one['kind'] === 'items') {!! $tick("parts.$at.many", 'Number of each').$tick("parts.$at.each", 'Price of one').$tick("parts.$at.head", 'First row in your colour').$tick("parts.$at.stripes", 'Every second row grey') !!} @endif
                    {!! $pick("parts.$at.when", 'Shown', Own::WHEN) !!}
                </div>
            </section>
            @endif
            <section class="bxd-box"><h2>Put in</h2><div class="bxd-bar" style="margin-top: .8rem">@foreach (Own::KINDS as $key => $word)<button type="button" class="bxd-key" wire:key="k-{{ $key }}" wire:click="put('{{ $key }}')">{{ $word }}</button>@endforeach</div></section>
            <section class="bxd-box"><h2>The sheet</h2>
                <div class="bxd-form">
                    <label class="bxd-field"><span>Name of this design</span><input class="bxd-in" type="text" maxlength="80" wire:model.live.debounce.500ms="name"></label>
                    <label class="bxd-field"><span>Your colour</span><input class="bxd-in" type="color" wire:model.live.debounce.400ms="look.accent"></label>
                    {!! $pick('look.edge', 'Coloured edge', Own::EDGES).$pick('look.margin', 'Room around it', Own::MARGINS).$pick('look.sheet', 'Paper', ['a4' => 'A4', 'letter' => 'Letter']) !!}
                    <label class="bxd-field"><span>Letters, 8 to 14</span><input class="bxd-in" type="number" min="8" max="14" wire:model.live.debounce.400ms="look.text"></label>
                    {!! $tick('look.pages', 'Number the pages') !!}
                </div>
            </section>
        </div>
    </div>
    <p class="bxd-soft">Invoices by <a href="https://zrzur.com" target="_blank" rel="noopener" style="color: var(--go); font-weight: 600">zrzur.com</a></p>
</div>
</x-filament-panels::page>
