<?php

namespace Paymenter\Extensions\Others\BloxentInvoices\Admin\Resources;

use App\Admin\Resources\InvoiceResource;
use App\Models\Invoice;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Paymenter\Extensions\Others\BloxentInvoices\Books;
use Paymenter\Extensions\Others\BloxentInvoices\Join;
use Paymenter\Extensions\Others\BloxentInvoices\Models\Note;
use Paymenter\Extensions\Others\BloxentInvoices\Paper;
use DomainException;

class BillResource extends Resource
{
    protected static ?string $model = Invoice::class;

    protected static string|\BackedEnum|null $navigationIcon = 'ri-file-list-3-line';

    protected static ?string $navigationLabel = 'Bills and lists';

    protected static string|\UnitEnum|null $navigationGroup = 'Invoices';

    protected static ?string $modelLabel = 'bill';

    protected static ?string $slug = 'bloxent-invoices';

    protected static bool $isGloballySearchable = false;

    public static function canViewAny(): bool
    {
        return (bool) auth()->user()?->hasPermission('admin.bxinvoices.use');
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        return $table->defaultSort('id', 'desc')->modifyQueryUsing(fn ($query) => $query->with(['user', 'items', 'currency', 'adjustmentNotes'])->addSelect(['bx_note' => Note::select('private')->whereColumn('invoice_id', 'invoices.id')->limit(1)]))
            ->columns([
                TextColumn::make('number')->state(fn (Invoice $record): string => $record->number ?: "#$record->id")->searchable()->url(fn (Invoice $record): string => InvoiceResource::getUrl('view', ['record' => $record]))->description(fn (Invoice $record): ?string => $record->bx_note),
                TextColumn::make('user.email')->label('Customer')->searchable()->placeholder('Deleted'),
                TextColumn::make('sum')->label('Total')->state(fn (Invoice $record): string => (string) $record->formattedTotal),
                TextColumn::make('status')->formatStateUsing(fn (string $state): string => ucfirst($state))->color(fn (string $state): string => ['paid' => 'success', 'pending' => 'warning'][$state] ?? 'gray'),
                TextColumn::make('due_at')->label('Due')->date()->sortable(),
                TextColumn::make('created_at')->label('Made')->date()->sortable(),
            ])
            ->filters([SelectFilter::make('status')->options(['pending' => 'Pending', 'paid' => 'Paid', 'cancelled' => 'Cancelled'])->multiple()])
            ->recordActions([
                Action::make('pdf')->label('PDF')->icon('ri-download-line')->color('gray')->schema([\Filament\Forms\Components\Select::make('layout')->label('Design')->options(fn (): array => Paper::layouts())->default(fn () => isset(Paper::layouts()[Paper::$is['layout'] ?? '']) ? Paper::$is['layout'] : 'plain')->required()])->modalHeading('Look at it in a design')->modalSubmitActionLabel('Download')
                    ->action(fn (Invoice $record, array $data) => response()->streamDownload(fn () => print (Paper::of($record, $data['layout'])->output()), $record->pdfDownloadFilename())),
                Action::make('note')->label('Note')->icon('ri-sticky-note-line')->fillForm(fn (Invoice $record): array => Note::where('invoice_id', $record->id)->first()?->only(['public', 'private']) ?? [])->schema([
                    Textarea::make('public')->label('For the customer')->rows(3)->maxLength(2000)->helperText('Stands on the page of the bill and on its PDF.'),
                    Textarea::make('private')->label('For us')->rows(3)->maxLength(2000)->helperText('Only here.'),
                ])->action(function (Invoice $record, array $data): void {
                    array_filter($data) ? Note::updateOrCreate(['invoice_id' => $record->id], $data) : Note::where('invoice_id', $record->id)->delete();
                }),
            ])
            ->toolbarActions([
                BulkAction::make('join')->label('Make one of them')->icon('ri-merge-cells-horizontal')->requiresConfirmation()->modalDescription('Open bills of one customer and one currency, for services that run already, with nothing paid on them. The old ones are cancelled and say where they went.')
                    ->action(function (Collection $records): void {
                        try {
                            if ($records->pluck('user_id')->unique()->count() !== 1) {
                                throw new DomainException;
                            }
                            $new = Join::make((int) $records->first()->user_id, $records->modelKeys());
                            Notification::make()->title('Now it is '.($new->number ?: "#$new->id"))->success()->send();
                        } catch (DomainException) {
                            Notification::make()->title('These cannot be joined')->body('They need the same customer, the same currency and running services, and nothing may be paid yet.')->danger()->send();
                        }
                    }),
                BulkAction::make('zip')->label('Download as PDFs')->icon('ri-folder-zip-line')->action(fn (Collection $records) => Books::zip($records, 'invoices.zip')),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => BillResource\Pages\ListBills::route('/')];
    }
}
