<?php

namespace Paymenter\Extensions\Others\BloxentInvoices\Admin\Pages;

use App\Models\Extension;
use App\Models\Invoice;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Enums\Width;
use Illuminate\Support\Str;
use Livewire\Attributes\Url;
use Paymenter\Extensions\Others\BloxentInvoices\Models\Design;
use Paymenter\Extensions\Others\BloxentInvoices\Own;
use Paymenter\Extensions\Others\BloxentInvoices\Paper;

/** The bill, put together on the sheet itself. */
class Designer extends Page
{
    protected string $view = 'bxinvoices::designer';

    protected static string|\BackedEnum|null $navigationIcon = 'ri-layout-masonry-line';

    protected static string|\UnitEnum|null $navigationGroup = 'Invoices';

    protected static ?string $title = 'Design of the bill';

    protected static ?string $slug = 'bloxent-invoices-design';

    protected static ?int $navigationSort = 50;

    protected Width|string|null $maxContentWidth = Width::Full;

    #[Url(as: 'design')]
    public int $id = 0;

    public string $name = '';

    /** @var list<array<string, mixed>> */
    public array $parts = [];

    public array $look = [];

    public string $picked = '';

    public string $state = 'pending';

    public bool $changed = false;

    /** What it was before the last changes. */
    public array $was = [];

    public static function canAccess(): bool
    {
        return (bool) auth()->user()?->hasPermission('admin.bxinvoices.design');
    }

    public function mount(): void
    {
        ($one = Design::find($this->id) ?? Design::find(self::used()) ?? Design::orderBy('id')->first()) ? $this->open($one->id) : $this->begin('clear');
    }

    private static function used(): int
    {
        return preg_match('/^own-(\d+)$/', (string) (Paper::$is['layout'] ?? ''), $m) ? (int) $m[1] : 0;
    }

    public function open(int $id): void
    {
        $one = Design::findOrFail($id);
        [$this->id, $this->name, $this->parts, $this->look, $this->picked, $this->changed, $this->was] = [$one->id, $one->name, $one->parts, $one->look, '', false, []];
    }

    /** A new one from one of ours. It is kept only when it is saved. */
    public function begin(string $from): void
    {
        $one = Own::starts()[$from] ?? Own::starts()['clear'];
        [$this->id, $this->name, $this->parts, $this->look, $this->picked, $this->changed, $this->was] = [0, $one['name'], Own::parts($one['parts']), Own::look($one['look'] + ['accent' => (string) (Paper::$is['accent'] ?? '')]), '', true, []];
    }

    private function remember(): void
    {
        $this->was = array_slice([...$this->was, ['parts' => $this->parts, 'look' => $this->look]], -12);
        $this->changed = true;
    }

    public function back(): void
    {
        $last = array_pop($this->was);
        if (is_array($last)) {
            [$this->parts, $this->look] = [Own::parts((array) ($last['parts'] ?? [])), Own::look((array) ($last['look'] ?? []))];
        }
    }

    public function updating(string $key): void
    {
        (str_starts_with($key, 'parts') || str_starts_with($key, 'look')) && $this->remember();
        $key === 'name' && $this->changed = true;
    }

    public function updated(): void
    {
        // Whatever the browser has sent: only what we know stays.
        [$this->parts, $this->look] = [Own::parts($this->parts), Own::look($this->look)];
        isset(Own::WHEN[$this->state]) && $this->state !== 'always' || $this->state = 'pending';
    }

    private function at(string $key): ?int
    {
        $at = array_search($key, array_column($this->parts, 'key'), true);

        return $at === false ? null : $at;
    }

    public function pick(string $key): void
    {
        $this->picked = $this->picked === $key || $this->at($key) === null ? '' : $key;
    }

    public function sort(array $keys): void
    {
        $this->remember();
        $at = array_flip(array_filter($keys, is_string(...)));
        $this->parts = collect($this->parts)->values()->sortBy(fn (array $one, int $i): int => $at[$one['key']] ?? 1000 + $i)->values()->all();
    }

    public function shift(string $key, int $by): void
    {
        $at = $this->at($key);
        $to = $at === null ? -1 : $at + ($by > 0 ? 1 : -1);
        if (isset($this->parts[$to])) {
            $this->remember();
            [$this->parts[$at], $this->parts[$to]] = [$this->parts[$to], $this->parts[$at]];
        }
    }

    /** Behind the one that is chosen, otherwise at the end. */
    public function put(string $kind): void
    {
        $new = Own::part(['kind' => $kind]);
        if ($new && count($this->parts) < Own::MOST) {
            $this->remember();
            array_splice($this->parts, ($this->at($this->picked) ?? count($this->parts) - 1) + 1, 0, [$new]);
            $this->picked = $new['key'];
        }
    }

    public function twice(string $key): void
    {
        $at = $this->at($key);
        if ($at !== null && count($this->parts) < Own::MOST) {
            $this->remember();
            array_splice($this->parts, $at + 1, 0, [['key' => $new = Str::lower(Str::random(10))] + $this->parts[$at]]);
            $this->picked = $new;
        }
    }

    public function drop(string $key): void
    {
        $at = $this->at($key);
        if ($at !== null) {
            $this->remember();
            array_splice($this->parts, $at, 1);
            $this->picked = '';
        }
    }

    public function keep(): void
    {
        $one = Design::find($this->id) ?? new Design;
        $one->fill(['name' => $this->name, 'parts' => $this->parts, 'look' => $this->look])->save();
        [$this->id, $this->name, $this->changed] = [$one->id, $one->name, false];
        Notification::make()->title('Saved')->success()->send();
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('pdf')->label('As a PDF')->color('gray')->icon('ri-file-pdf-2-line')->schema([
                Select::make('bill')->label('Bill')->options(fn (): array => ['' => 'A made-up one'] + Invoice::with('user')->latest('id')->limit(20)->get()->mapWithKeys(fn (Invoice $one): array => [$one->id => ($one->number ?: "#$one->id").', '.$one->user_name])->all())->default('')->selectablePlaceholder(false),
                Select::make('language')->options(['en' => 'English', 'ar' => 'Arabic', 'de' => 'German', 'fr' => 'French', 'es' => 'Spanish', 'ru' => 'Russian', 'zh' => 'Chinese'])->default('en')->required()->selectablePlaceholder(false),
            ])->modalHeading('The real thing')->modalSubmitActionLabel('Download')->action(function (array $data) {
                $bill = Invoice::find((int) ($data['bill'] ?? 0)) ?? Own::sample($this->state);
                $before = app()->getLocale();
                app()->setLocale($data['language']);
                try {
                    $pdf = Paper::own($bill, ['parts' => Own::parts($this->parts), 'look' => Own::look($this->look)])->output();
                } finally {
                    app()->setLocale($before);
                }

                return response()->streamDownload(fn () => print ($pdf), 'bill.pdf', ['Content-Type' => 'application/pdf']);
            }),
            Action::make('delete')->color('danger')->icon('ri-delete-bin-line')->visible(fn (): bool => $this->id > 0 && $this->id !== self::used())->requiresConfirmation()->action(function (): void {
                Design::whereKey($this->id)->whereKeyNot(self::used())->delete();
                $this->id = 0;
                $this->mount();
            }),
            Action::make('use')->label(fn (): string => $this->id && $this->id === self::used() ? 'In use' : 'Use this one')->color('gray')->disabled(fn (): bool => ! $this->id || $this->changed || $this->id === self::used())->requiresConfirmation()->modalDescription('Every bill is then drawn like this, also the old ones when somebody loads them again.')->action(function (): void {
                if (! Design::whereKey($this->id)->exists()) {
                    return;
                }
                Extension::where('extension', 'BloxentInvoices')->firstOrFail()->settings()->updateOrCreate(['key' => 'layout'], ['value' => "own-$this->id"]);
                Paper::$is['layout'] = "own-$this->id";
            }),
            Action::make('keep')->label('Save')->icon('ri-save-line')->disabled(fn (): bool => ! $this->changed)->action(fn () => $this->keep()),
        ];
    }

    protected function getViewData(): array
    {
        return ['f' => Paper::facts(Own::sample($this->state), Own::look($this->look), true), 'designs' => Design::orderBy('id')->pluck('name', 'id')->all(), 'used' => self::used(), 'one' => ($at = $this->at($this->picked)) === null ? null : $this->parts[$at], 'at' => $at];
    }
}
