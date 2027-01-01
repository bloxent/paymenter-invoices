<?php
// tests/run.php: runs in a Paymenter with this extension in place, everything is rolled back at the end. Started by tests/run.sh.
chdir('/app');
require '/app/vendor/autoload.php';
$app = require '/app/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

if (! class_exists(PHPUnit\Framework\Assert::class)) require '/tmp/bx-assert.php';
use App\Events\Invoice\GeneratePdf;
use App\Helpers\ExtensionHelper;
use App\Models\{Category, Credit, Currency, Extension, Invoice, Order, Product, Role, Service, User};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{Auth, Bus, DB, Event, Mail, Route, Schema};
use Illuminate\Support\Str;
use Livewire\Livewire;
use Paymenter\Extensions\Others\BloxentInvoices\{BloxentInvoices, Books, Join, Paper, Script};
use Paymenter\Extensions\Others\BloxentInvoices\Admin\Resources\BillResource;
use Paymenter\Extensions\Others\BloxentInvoices\Admin\Resources\BillResource\Pages\ListBills;
use Paymenter\Extensions\Others\BloxentInvoices\Livewire\Together;
use Paymenter\Extensions\Others\BloxentInvoices\{Own};
use Paymenter\Extensions\Others\BloxentInvoices\Models\{Design, Note};

$good = $bad = 0;
function is(string $what, mixed $want, mixed $got): void
{
    global $good, $bad;
    if ($want === $got) { $good++; return; }
    $bad++; echo "WRONG  $what: wanted ".json_encode($want, 256).', got '.Str::limit(json_encode($got, 256), 300)."\n";
}
function has(string $what, string $needle, string $in, bool $yes = true): void { is($what, $yes, str_contains($in, $needle)); }

if (! Schema::hasTable('ext_bloxent_invoices_notes')) { echo "Turn the extension on first.\n"; exit(1); }
$app->instance('db.transactions', $tm = new Illuminate\Foundation\Testing\DatabaseTransactionsManager([DB::getDefaultConnection()])); DB::connection()->setTransactionManager($tm);
DB::beginTransaction();
// What waits for the end of an answer runs once, as in a real shop, and not again after each of the next ones.
Illuminate\Support\Facades\Event::listen(Illuminate\Foundation\Events\Terminating::class, fn () => (function () { [$all, $this->terminatingCallbacks] = [$this->terminatingCallbacks, []]; foreach ($all as $one) $this->call($one); })->call(app()));
try {
    Mail::fake(); Bus::fake([App\Jobs\Server\CreateJob::class, App\Jobs\Server\UnsuspendJob::class]); $cur = Currency::first()->code;
    config($ours = ['settings.default_currency' => $cur, 'settings.mail_disable' => true, 'settings.mail_must_verify' => false, 'settings.tax_enabled' => false, 'settings.invoice_proforma' => false, 'settings.logo' => null]); Event::listen(Illuminate\Routing\Events\RouteMatched::class, fn () => config($ours));
    if (! class_exists(Paper::class) || Paper::$is === []) (new BloxentInvoices([]))->boot();
    Paper::$is = ['layout' => 'plain', 'accent' => '#1d4ed8', 'before' => 'HELLO', 'open' => 'PLEASE PAY', 'paid' => 'THANKS', 'foot' => 'COMPANY 1', 'font' => null]; Together::$on = true;
    $person = fn (?int $role = null) => tap(User::create(['first_name' => 'T', 'last_name' => 'T', 'email' => Str::random(12).'@example.com', 'password' => Str::random(30)]), fn ($u) => $u->forceFill(['role_id' => $role, 'email_verified_at' => now()])->save())->fresh();
    $p = Product::create(['name' => 'Box', 'slug' => 'b-'.Str::lower(Str::random(8)), 'category_id' => Category::create(['name' => 'T', 'slug' => 't-'.Str::lower(Str::random(6))])->id]); $plan = $p->plans()->create(['name' => 'm', 'type' => 'recurring', 'billing_period' => 1, 'billing_unit' => 'month']); $plan->prices()->create(['currency_code' => $cur, 'price' => 10]);
    $service = function (User $u, string $state = 'active', int $days = 5) use ($cur, $p, $plan) { $o = Order::create(['user_id' => $u->id, 'currency_code' => $cur]); $s = Service::withoutEvents(fn () => $o->services()->create(['user_id' => $u->id, 'currency_code' => $cur, 'product_id' => $p->id, 'plan_id' => $plan->id, 'price' => 10, 'quantity' => 1])); DB::table('services')->where('id', $s->id)->update(['status' => $state, 'expires_at' => now()->addDays($days)->startOfSecond()]); return $s->fresh(); };
    $bill = function (User $u, float $price = 10, ?Service $s = null, int $due = 5, array $w = []) use ($cur) { $i = new Invoice($w + ['user_id' => $u->id, 'currency_code' => $cur, 'status' => 'pending', 'due_at' => now()->addDays($due)]); $i->send_create_email = false; $i->save(); $i->items()->create(['price' => $price, 'quantity' => 1, 'description' => 'Box (now)'] + ($s ? ['reference_type' => Service::class, 'reference_id' => $s->id] : [])); return $i->fresh(); };

    // Letters.
    $line = fn (string $t) => Script::line($t, true);
    is('joined and turned', mb_chr(0xFE93).mb_chr(0xFEAD).mb_chr(0xFEEE).mb_chr(0xFE97).mb_chr(0xFE8E).mb_chr(0xFED3), $line('فاتورة'));
    is('lam alef', mb_chr(0xFEFB), $line('لا')); is('lam alef joined', mb_chr(0xFEFC).mb_chr(0xFE91), $line('بلا')); is('marks leave', $line('شكرا'), $line('شُكرًا'));
    is('numbers stay', '12.50 '.$line('سعر'), $line('سعر 12.50')); is('money stays with its number', '$9.50 '.$line('سعر'), $line('سعر $9.50')); is('percent too', '20% '.$line('سعر'), $line('سعر 20%')); has('address stays', 'help@example.com', $line('اكتب إلى help@example.com الآن')); is('brackets turn', '('.$line('سعر').')', $line('(سعر)'));
    is('English in an Arabic page stays', 'Box (Jan 1, 2027)', Script::html('Box (Jan 1, 2027)', 90, true)); is('English escaped', '&lt;b&gt;', Script::html('<b>')); has('Arabic escaped', '<script>', Script::html('سعر <script>', 90, true), false); is('lines', "a<br>\nb", Script::html("a\nb")); is('wrapped, first line first', $line('سعر سعر').'<br>'.$line('باب'), Script::html('سعر سعر باب', 8, true)); is('nothing', '', Script::html(null, 90, true)); is('bad bytes do not break it', true, is_string(Script::html("a\xff", 90, true)));
    foreach (['#ABCDEF' => '#abcdef', '#abc' => '#aabbcc', 'hsl(0, 100%, 50%)' => '#ff0000', 'hsl(120 100% 25%)' => '#008000', 'red;}x' => '#1d4ed8', '' => '#1d4ed8'] as $in => $out) is("colour $in", $out, Paper::colour($in));
    is('light colours', [true, false], [Paper::light('#c8ff33'), Paper::light('#1d4ed8')]);

    // Paper.
    $n = $person(); $other = $person(); $s1 = $service($n); $s2 = $service($n, 'suspended', -2); $s3 = $service($n); $i = $bill($n, 10, $s1);
    $html = null; $draw = function (Invoice $one, string $layout = 'plain') use (&$html) { Paper::$is['layout'] = $layout; $html = ''; Illuminate\Support\Facades\View::composer('bxinvoices::paper', function ($v) { $GLOBALS['seen'] = $v->getData(); $GLOBALS['tongue'] = app()->getLocale(); }); return Paper::of($one)->output(); };
    $words = function (Invoice $one, string $layout = 'plain') use ($draw) { $draw($one, $layout); return view('bxinvoices::paper', $GLOBALS['seen'])->render(); };
    foreach (array_keys(Paper::LAYOUTS) as $l) { is("$l is a PDF", '%PDF', substr($draw($i, $l), 0, 4)); $w = $words($i, $l); foreach ([(string) $i->number ?: "#$i->id", 'Box (now)', (string) $i->formattedTotal, 'HELLO', 'PLEASE PAY', 'COMPANY 1'] as $x) has("$l has $x", e($x), $w); has("$l without the words for paid", 'THANKS', $w, false); }
    Note::create(['invoice_id' => $i->id, 'public' => 'FOR YOU <b>', 'private' => 'SECRET']); $w = $words($i); has('note on paper, escaped', 'FOR YOU &lt;b&gt;', $w); has('ours stays ours', 'SECRET', $w, false);
    foreach (['ar', 'de', 'es', 'fr', 'ru', 'zh', 'en'] as $l) { app()->setLocale($l); is("in $l", ['%PDF', $l], [substr($draw($i->fresh(), 'side'), 0, 4), app()->getLocale()]); if ($l === 'zh') is('Chinese without a font is English', 'en', $GLOBALS['tongue']); } app()->setLocale('en');
    Paper::$is['layout'] = 'plain'; $e = new GeneratePdf($i); event($e); is('ours is used', true, $e->hasPdf()); $e = new GeneratePdf($i); $e->setPdfFromContent('x'); event($e); is('one that is there stays', null, $e->pdf); Paper::$is['layout'] = 'paymenter'; $e = new GeneratePdf($i); event($e); is('that of Paymenter', false, $e->hasPdf()); Paper::$is['layout'] = 'plain';
    $long = $bill($n, 1); foreach (range(1, 70) as $k) $long->items()->create(['price' => 1, 'quantity' => 1, 'description' => "Thing $k"]); is('many lines, several pages', true, preg_match_all('~/Type /Page\b(?!s)~', $draw($long->fresh())) > 1); $long->delete();
    is('no items, no user', '%PDF', substr($draw(tap(Invoice::create(['user_id' => $n->id, 'currency_code' => $cur, 'status' => 'pending', 'due_at' => null]), fn ($x) => $x->setRelation('user', null))), 0, 4)); Invoice::where('user_id', $n->id)->whereDoesntHave('items')->delete();

    // A design of one's own.
    $clean = Own::part(['kind' => 'text', 'width' => 7, 'side' => 'x"', 'size' => ['a'], 'ink' => 'red;', 'text' => str_repeat('a', 3000), 'high' => 9999, 'key' => 'A"><b', 'when' => null]); is('only what we know', [12, 'start', 'normal', 'ink', 2000, 300, 'always', true], [$clean['width'], $clean['side'], $clean['size'], $clean['ink'], strlen($clean['text']), $clean['high'], $clean['when'], (bool) preg_match('/^[a-z0-9]{10}$/', $clean['key'])]); is('no such part', [null, null], [Own::part(['kind' => 'php']), Own::part([])]);
    is('a list stands alone', 12, Own::part(['kind' => 'items', 'width' => 6])['width']); $same = Own::parts([['kind' => 'line', 'key' => 'aaaaaaaa'], ['kind' => 'line', 'key' => 'aaaaaaaa'], 'x', ['kind' => 'nope']]); is('two keys are never the same', [2, 2], [count($same), count(array_unique(array_column($same, 'key')))]); is('not without end', Own::MOST, count(Own::parts(array_fill(0, 200, ['kind' => 'line'])))); is('the sheet', ['#1d4ed8', 'a4', 'normal', 'none', 14, false], array_values(Own::look(['accent' => 'red}', 'sheet' => 'x', 'text' => 99])));
    $r = Own::rows(Own::parts([['kind' => 'logo', 'width' => 6], ['kind' => 'title', 'width' => 6], ['kind' => 'note', 'width' => 4], ['kind' => 'us', 'width' => 9], ['kind' => 'code', 'width' => 3, 'when' => 'paid']]), 'pending'); is('rows of twelve', [['logo', 'title'], ['note'], ['us']], array_map(fn ($x) => array_column($x, 'kind'), $r)); $r = Own::rows(Own::parts([['kind' => 'us', 'width' => 9], ['kind' => 'code', 'width' => 3, 'when' => 'paid']]), 'paid'); is('shown when paid', 2, count($r[0]));
    $before = DB::table('invoices')->count(); foreach (Own::starts() as $k => $d) foreach (['pending', 'paid', 'cancelled'] as $st) foreach (['en', 'ar'] as $l) { app()->setLocale($l); is("$k $st $l", '%PDF', substr(Paper::own(Own::sample($st), ['parts' => Own::parts($d['parts']), 'look' => Own::look($d['look'])])->output(), 0, 4)); } app()->setLocale('en'); is('the sample is never kept', $before, DB::table('invoices')->count());
    $sheet = function (Invoice $one, array $parts, array $look = []) { Paper::$is['foot'] = 'COMPANY 1'; $f = Paper::facts($one->fresh(), Own::look($look)); return view('bxinvoices::own', ['f' => $f, 'rows' => Own::rows(Own::parts($parts), $one->status), 'font' => null, 'foot' => 'COMPANY 1'])->render(); }; $all = array_map(fn ($k) => ['kind' => $k, 'text' => 'Dear {customer} <i>, {total} {number} {link} {nothing}'], array_keys(Own::KINDS)); $w = $sheet($i->fresh(), $all);
    foreach ([(string) ($i->number ?: "#$i->id"), 'Box (now)', e((string) $i->formattedTotal), 'PLEASE PAY', 'HELLO', 'COMPANY 1', 'FOR YOU &lt;b&gt;', 'Dear T T &lt;i&gt;', route('invoices.show', $i->id), '{nothing}', 'page-break-before', 'data:image/png;base64,'] as $x) has("own has $x", $x, $w); has('the secret stays ours', 'SECRET', $w, false); has('no markup of others', '<i>', $w, false); has('nothing only for the editor', 'bxp-none', $w, false);
    $png = imagecreatefromstring(base64_decode(substr(Own::code('https://example.com/invoices/1'), 22))); is('a square code', true, imagesx($png) === imagesy($png) && imagesx($png) > 100);
    $many = $bill($n, 1); foreach (range(1, 70) as $k) $many->items()->create(['price' => 1, 'quantity' => 1, 'description' => "Thing $k"]); is('a long list goes on over pages', true, preg_match_all('~/Type /Page\b(?!s)~', Paper::own($many->fresh(), ['parts' => Own::parts(Own::starts()['scan']['parts']), 'look' => Own::look(['pages' => true])])->output()) > 1); $many->delete();
    $mine = Design::create(['name' => ' Mine ', 'parts' => [['kind' => 'text', 'text' => 'ONLYMINE'], ['kind' => 'bad']], 'look' => ['accent' => '#abc']]); is('kept clean', ['Mine', 1, '#aabbcc'], [$mine->name, count($mine->fresh()->parts), $mine->fresh()->look['accent']]); is('to choose from', 'Your own: Mine', Paper::layouts()["own-$mine->id"] ?? null); Paper::$is['layout'] = "own-$mine->id"; $drawn = null; Illuminate\Support\Facades\View::composer('bxinvoices::own', function ($v) use (&$drawn) { $drawn = $v->getData(); }); $e = new GeneratePdf($i->fresh()); event($e); is('it is used', ['ONLYMINE', true], [$drawn['rows'][0][0]['text'] ?? null, $e->hasPdf()]); Paper::$is['layout'] = 'own-999999999'; $drawn = null; $e = new GeneratePdf($i->fresh()); event($e); is('one that is gone is plain', [null, true], [$drawn, $e->hasPdf()]);
    Filament\Facades\Filament::setCurrentPanel(Filament\Facades\Filament::getPanel('admin')); $role = fn (array $p) => Role::create(['name' => 't'.Str::random(5), 'permissions' => $p])->id; $D = Paymenter\Extensions\Others\BloxentInvoices\Admin\Pages\Designer::class; Auth::login($person($role(['admin.bxinvoices.use']))); is('not for everybody', false, $D::canAccess()); Auth::login($person($role(['admin.bxinvoices.design']))); is('with the right', true, $D::canAccess());
    Paper::$is['layout'] = 'plain'; $l = Livewire::test($D); is('opens what is there', ['Mine', 1, false], [$l->get('name'), count($l->get('parts')), $l->get('changed')]); has('the sheet is there', 'ONLYMINE', $l->html()); $l->call('put', 'items')->call('put', 'evil'); is('put in', ['text', 'items'], array_column($l->get('parts'), 'kind')); $keys = array_column($l->get('parts'), 'key'); $l->call('sort', array_reverse($keys)); is('pulled', ['items', 'text'], array_column($l->get('parts'), 'kind')); $l->call('back'); is('one step back', ['text', 'items'], array_column($l->get('parts'), 'kind')); $l->call('shift', $keys[0], 1); is('moved down', ['items', 'text'], array_column($l->get('parts'), 'kind')); $l->call('shift', $keys[0], 1); is('not over the end', 'text', $l->get('parts')[1]['kind']);
    $l->call('twice', $keys[0]); is('copied with a new key', [3, 3], [count($l->get('parts')), count(array_unique(array_column($l->get('parts'), 'key')))]); $l->call('drop', $l->get('picked')); is('taken out', 2, count($l->get('parts'))); $l->set('parts.1.text', '<script>x</script>')->set('parts.1.width', '6')->set('look.accent', 'red;')->set('look.sheet', 'letter'); is('written', [6, '#1d4ed8', 'letter'], [$l->get('parts')[1]['width'], $l->get('look')['accent'], $l->get('look')['sheet']]); has('escaped on the sheet', '<script>x', $l->html(), false); is('not kept yet', 1, count($mine->fresh()->parts)); $l->call('keep'); is('kept', [2, false], [count($mine->fresh()->parts), $l->get('changed')]);
    $x = Extension::where('extension', 'BloxentInvoices')->first(); $l->callAction('use'); is('turned on', "own-$mine->id", $x->settings()->where('key', 'layout')->value('value')); $l = Livewire::test($D); is('not deleted while in use', false, str_contains($l->html(), "mountAction('delete')")); foreach (array_keys(Own::starts()) as $k) { $l->call('begin', $k); is("begins with $k", [0, true], [$l->get('id'), $l->get('changed')]); } $l->call('keep'); is('a second one', 2, Design::whereIn('id', [$mine->id, $l->get('id')])->count()); $l->callAction('delete'); is('gone', [1, $mine->id], [Design::where('id', '>=', $mine->id)->count(), $l->get('id')]); $l->callAction('pdf', ['bill' => (string) $i->id, 'language' => 'ar']); is('the real thing', '%PDF', substr(base64_decode($l->effects['download']['content'] ?? ''), 0, 4)); Auth::logout(); app()->setLocale('en'); Paper::$is['layout'] = 'plain';

    // Joining.
    $ids = fn ($all) => $all->pluck('id')->sort()->values()->all();
    $two = $bill($n, 20, $s2, -2); $three = $bill($n, 30, $s3, 9); is('all three', [$i->id, $two->id, $three->id], $ids(Join::best($n->id)));
    $not = ['of another' => $bill($other, 5, $service($other)), 'paid' => $bill($n, 5, $s1, 5, ['status' => 'paid']), 'without service' => $bill($n, 5), 'first order' => $bill($n, 5, $service($n, 'pending'))];
    $credit = $bill($n, 5); $credit->items()->update(['reference_type' => Credit::class, 'reference_id' => 1]); $not['credit'] = $credit; $part = $bill($n, 5, $s1); ExtensionHelper::addPayment($part->id, null, 1, null, 'part'); $not['partly paid'] = $part; $mixed = $bill($n, 5, $s1); $mixed->items()->create(['price' => 1, 'quantity' => 1, 'description' => 'by hand']); $not['mixed'] = $mixed;
    is('the others stay out', [$i->id, $two->id, $three->id], $ids(Join::of($n->id)));
    foreach ($not as $why => $one) is("not $why", 'changed', (function () use ($n, $i, $one) { try { Join::make($n->id, [$i->id, $one->id]); return 'joined'; } catch (DomainException $e) { return $e->getMessage(); } })());
    is('not one alone, not twice the same', ['changed', 'changed'], array_map(function ($a) use ($n) { try { Join::make($n->id, $a); return 'joined'; } catch (DomainException $e) { return $e->getMessage(); } }, [[$i->id], [$i->id, $i->id]]));
    is('nothing happened', 'pending', $i->fresh()->status);
    Auth::login($other); has('one bill: no box', 'wire:click="join"', Livewire::test(Together::class)->html(), false);
    Auth::login($n); $l = Livewire::test(Together::class); has('says how many', '3 open bills', $l->html()); $l->call('join'); $new = Invoice::where('user_id', $n->id)->latest('id')->first();
    is('sum, due first, owner', [60.0, now()->subDays(2)->toDateString(), $n->id, 'pending', 3], [(float) $new->total, $new->due_at->toDateString(), $new->user_id, $new->status, $new->items->count()]); $l->assertRedirect(route('invoices.show', [$new, 'pay' => true]));
    is('old ones cancelled', ['cancelled'], Invoice::whereKey([$i->id, $two->id, $three->id])->pluck('status')->unique()->values()->all()); has('and say where', (string) ($new->number ?: "#$new->id"), (string) $i->fresh()->cancellation_reason); is('services as before', ['active', 'suspended', 'active'], [$s1->fresh()->status, $s2->fresh()->status, $s3->fresh()->status]);
    has('the cancelled one says so on paper', 'Paid together', $words($i->fresh())); $before = [$s1->fresh()->expires_at, $s3->fresh()->expires_at];
    is('again: nothing left', 0, max(0, Join::best($n->id)->count() - 1)); $l = Livewire::test(Together::class)->call('join'); is('no second one', $new->id, Invoice::where('user_id', $n->id)->max('id'));
    // The nightly job must not write new bills beside it.
    is('the services have an open bill', [true, true, true], array_map(fn ($s) => $s->invoices()->where('status', 'pending')->exists(), [$s1->fresh(), $s2->fresh(), $s3->fresh()]));
    ExtensionHelper::addPayment($new->id, null, 60, null, 'BANK-1'); is('paid', 'paid', $new->fresh()->status); is('each service longer by a month, once', [$before[0]->addMonth()->toDateString(), $before[1]->addMonth()->toDateString()], [$s1->fresh()->expires_at->toDateString(), $s3->fresh()->expires_at->toDateString()]);
    has('paid on paper', 'THANKS', $words($new->fresh())); has('and no more please', 'PLEASE PAY', $words($new->fresh()), false);
    Together::$on = false; $bill($n, 1, $s1); $bill($n, 1, $s3); $l = Livewire::test(Together::class); has('turned off', 'wire:click="join"', $l->html(), false); $l->call('join')->assertStatus(403); Together::$on = true;

    // Lists.
    $row = array_combine(Books::COLUMNS, Books::row($new->fresh())); is('row', ['paid', '60.00', '0.00', '60.00', 'BANK-1', $n->email, 'credit or by hand'], [$row['state'], $row['net'], $row['tax'], $row['total'], $row['references'], $row['email'], $row['paid_with']]); $row = array_combine(Books::COLUMNS, Books::row($i->fresh())); is('cancelled row adds up', ['10.00', '-10.00', '0.00'], [$row['net'], $row['adjusted'], $row['total']]);
    $n->update(['first_name' => '=1+1']); DB::table('invoice_snapshots')->where('invoice_id', $new->id)->update(['name' => '=HYPERLINK("x")']); ob_start(); Books::csv(now()->toDateString(), now()->toDateString(), 'paid')->sendContent(); $csv = ob_get_clean(); $lines = array_filter(explode("\n", $csv)); is('heading and mark', "\u{FEFF}number;date", substr($csv, 0, 14)); has('no formula from a customer', "'=HYPERLINK", $csv); has('minus numbers stay numbers', "'-", $csv, false); is('only paid ones', true, ! str_contains($csv, ';cancelled;') && str_contains($csv, ';paid;')); ob_start(); Books::csv('2001-01-01', '2001-01-02', null, ',')->sendContent(); is('empty time: only the heading', 1, count(array_filter(explode("\n", ob_get_clean()))));
    $z = new ZipArchive; $z->open(Books::zip([$i->fresh(), $new->fresh()], 'x.zip')->getFile()->getPathname()); is('zip', [2, '%PDF'], [$z->numFiles, substr($z->getFromIndex(0), 0, 4)]);

    // Administration.
    $chief = $person(Role::create(['name' => 't'.Str::random(5), 'permissions' => ['admin.bxinvoices.use']])->id); $plain = $person(Role::create(['name' => 'u'.Str::random(5), 'permissions' => ['admin.tickets.view']])->id); $all = $person(Role::create(['name' => 'v'.Str::random(5), 'permissions' => ['*']])->id);
    foreach (['chief' => [$chief, true], 'other staff' => [$plain, false], 'customer' => [$n, false]] as $who => [$u, $may]) { Auth::login($u); is("$who may", $may, BillResource::canViewAny()); }
    Filament\Facades\Filament::setCurrentPanel(Filament\Facades\Filament::getPanel('admin')); Auth::login($all); $l = Livewire::test(ListBills::class); is('list', 200, $l->effects['errors'] ?? 200);
    $l->mountTableAction('note', $new->getKey()); $l->set('mountedActions.0.data.public', 'Hi there')->set('mountedActions.0.data.private', 'Watch'); $l->callMountedTableAction(); is('note kept', ['Hi there', 'Watch'], array_values(Note::where('invoice_id', $new->id)->first()?->only(['public', 'private']) ?? []));
    $l->mountTableAction('note', $new->getKey()); $l->set('mountedActions.0.data.public', '')->set('mountedActions.0.data.private', ''); $l->callMountedTableAction(); is('emptied: gone', 0, Note::where('invoice_id', $new->id)->count());
    $l->mountTableAction('pdf', $new->getKey()); $l->set('mountedActions.0.data.layout', 'slip'); $l->callMountedTableAction(); is('PDF comes down', '%PDF', substr(base64_decode($l->effects['download']['content'] ?? ''), 0, 4));
    $x = $bill($other, 7, $service($other)); $y = Invoice::where('user_id', $other->id)->where('id', '!=', $x->id)->first(); $count = Invoice::count(); $l->callTableBulkAction('join', [$x->getKey(), $new->getKey()]); is('two people: no', $count, Invoice::count()); $l->callTableBulkAction('join', [$x->getKey(), $y->getKey()]); is('one person: yes', [$count + 1, 'cancelled'], [Invoice::count(), $x->fresh()->status]);
    $l->mountAction('books'); $l->set('mountedActions.0.data.from', now()->toDateString())->set('mountedActions.0.data.to', now()->toDateString())->set('mountedActions.0.data.as', ','); $l->callMountedAction(); has('list comes down', 'number,date', base64_decode($l->effects['download']['content'] ?? '')); has('named by its time', now()->toDateString(), $l->effects['download']['name'] ?? '');

    // Whole pages last. Paymenter asks for other rights inside the administration.
    Filament\Facades\Filament::setCurrentPanel(null);
    $app->instance(Illuminate\Foundation\Vite::class, new class extends Illuminate\Foundation\Vite { public function __invoke($e, $b = null) { return new Illuminate\Support\HtmlString(''); } });
    $page = function (string $url, ?User $u) use ($app) { session()->flush(); $u ? Auth::login($u) : Auth::logout(); if ($u) session()->put('user_session', App\Models\UserSession::create(['user_id' => $u->id, 'last_activity' => now()])->ulid); Illuminate\Support\Once::flush(); return $app->make(Illuminate\Contracts\Http\Kernel::class)->handle(Request::create($url)); };
    $a = $bill($other, 3, $service($other)); $b = $bill($other, 4, $service($other)); Note::create(['invoice_id' => $a->id, 'public' => 'PAGE NOTE', 'private' => 'SECRET2']);
    $r = $page(route('invoices.show', $a), $other); is('page', 200, $r->getStatusCode()); has('note on the page', 'PAGE NOTE', $r->getContent()); has('not ours', 'SECRET2', $r->getContent(), false); has('button', 'wire:click="join"', $r->getContent());
    has('list of bills too', 'wire:click="join"', $page(route('invoices'), $other)->getContent()); has('not elsewhere', 'wire:click="join"', $page(route('home'), $other)->getContent(), false); is('another customer sees nothing', false, str_contains($page(route('invoices.show', $a), $n)->getContent(), 'PAGE NOTE'));
} catch (Throwable $e) {
    $bad++; echo 'BROKE  '.$e::class.': '.Str::limit($e->getMessage(), 600).' at '.$e->getFile().':'.$e->getLine()."\n".Str::limit($e->getTraceAsString(), 900)."\n";
} finally {
    while (DB::transactionLevel()) DB::rollBack();
}
echo "$good right, $bad wrong\n"; exit($bad ? 1 : 0);
