<?php

declare(strict_types=1);

namespace Modules\Pricing\Filament\Livewire;

use Filament\Actions\Action;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Notifications\Notification;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Contracts\Pagination\CursorPaginator;
use Illuminate\Contracts\Pagination\Paginator;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Modules\Core\Domain\Exceptions\DomainRuleViolation;
use Modules\Pricing\Application\Actions\SavePrice;
use Modules\Pricing\Domain\Models\Price;
use Modules\Pricing\Domain\Models\PriceList;
use Modules\Pricing\Filament\Support\PriceColumns;
use Modules\Pricing\Filament\Support\PriceForm;
use Modules\Pricing\Filament\Support\PricingLookups;
use Modules\Pricing\Infrastructure\VariantLookup;

/**
 * Body of the product form tab "Prices": prices of every variant of the product across all price
 * lists, inline-editable, plus a coverage summary per list. It saves on its own (no dependency on the
 * product form state), so it works inside any host form that renders ProductPricesTab.
 */
final class ProductPricesPanel extends Component implements HasActions, HasSchemas, HasTable
{
    use InteractsWithActions;
    use InteractsWithSchemas;
    use InteractsWithTable {
        getTableRecords as private tableRecordsWithoutPriming;
    }

    #[Locked]
    public int $productId = 0;

    /** @var list<int>|null */
    private ?array $variantIds = null;

    public function mount(int $productId): void
    {
        abort_unless(Gate::allows('viewAny', Price::class), 403);

        $this->productId = $productId;
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(fn (): Builder => Price::query()->whereIn('variant_id', $this->variantIds() ?: [0])->with('priceList'))
            ->modelLabel(__('pricing::prices.label'))
            ->pluralModelLabel(__('pricing::prices.plural'))
            ->defaultSort('id')
            ->paginated([10, 25, 50])
            ->columns(PriceColumns::make(withList: true))
            ->filters([
                SelectFilter::make('price_list_id')->label(__('pricing::prices.fields.price_list'))->options(fn (): array => PricingLookups::priceListOptions()),
            ])
            ->headerActions([$this->addAction()])
            ->recordActions([
                EditAction::make()
                    ->modalWidth('2xl')
                    ->fillForm(fn (Price $record): array => [
                        'price_list_id' => $record->price_list_id,
                        'variant_id' => $record->variant_id,
                        'min_quantity' => rtrim(rtrim((string) $record->min_quantity, '0'), '.'),
                        'amount' => $record->price?->minor,
                        'compare_at_amount' => $record->compare_at?->minor,
                        'valid_from' => $record->valid_from,
                        'valid_to' => $record->valid_to,
                    ])
                    ->schema(PriceForm::components(PriceForm::listCurrency(...), withList: true, variantIds: $this->variantIds(), variantLocked: true))
                    ->using(fn (Price $record, array $data, EditAction $action): Price => $this->save($action, $record, $data)),
                DeleteAction::make(),
            ])
            ->emptyStateIcon(Heroicon::OutlinedCurrencyDollar)
            ->emptyStateHeading(__('pricing::product_tab.empty.heading'))
            ->emptyStateDescription(__('pricing::product_tab.empty.description'))
            ->emptyStateActions([$this->addAction()]);
    }

    /**
     * Variant labels of the page in one batch instead of per row.
     *
     * @return Collection<int, Price>|Paginator<int, Price>|CursorPaginator<int, Price>
     */
    public function getTableRecords(): Collection|Paginator|CursorPaginator
    {
        $records = $this->tableRecordsWithoutPriming();
        $items = $records instanceof Paginator || $records instanceof CursorPaginator ? $records->items() : $records->all();

        app(VariantLookup::class)->prime(array_map(fn (mixed $price): int => (int) $price->variant_id, $items));

        return $records;
    }

    /**
     * Per price list: how many of the product's variants have an explicit price, and whether a list converts
     * missing ones automatically.
     *
     * @return list<array{code: string, currency: string, priced: int, total: int, auto: bool}>
     */
    public function coverage(): array
    {
        $variantIds = $this->variantIds();
        $priced = Price::query()->whereIn('variant_id', $variantIds ?: [0])
            ->select('price_list_id', DB::raw('count(distinct variant_id) as priced'))
            ->groupBy('price_list_id')
            ->pluck('priced', 'price_list_id');

        return PriceList::query()->where('is_active', true)->orderBy('code')->get()
            ->map(fn (PriceList $list): array => [
                'code' => $list->code,
                'currency' => $list->currency,
                'priced' => (int) ($priced[$list->id] ?? 0),
                'total' => count($variantIds),
                'auto' => $list->auto_convert,
            ])
            ->all();
    }

    public function render(): View
    {
        return view('pricing::livewire.product-prices-panel');
    }

    private function addAction(): Action
    {
        return Action::make('add')
            ->label(__('pricing::prices.actions.add'))
            ->icon(Heroicon::OutlinedPlus)
            ->modalWidth('2xl')
            ->modalHeading(__('pricing::prices.actions.add'))
            ->successNotificationTitle(__('pricing::prices.saved'))
            ->authorize(fn (): bool => Gate::allows('create', Price::class))
            ->schema(PriceForm::components(PriceForm::listCurrency(...), withList: true, variantIds: $this->variantIds()))
            ->action(function (array $data, Action $action): void {
                $this->save($action, null, $data);
            });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function save(Action $action, ?Price $price, array $data): Price
    {
        $listId = $price === null ? $data['price_list_id'] : $price->price_list_id;
        $variantId = $price === null ? $data['variant_id'] : $price->variant_id;

        $list = PriceList::query()->findOrFail((int) $listId);

        // The picker is limited to this product's variants, but the request is user input: enforce it.
        abort_unless(in_array($variantId, $this->variantIds(), true), 403);

        try {
            $saved = SavePrice::make()->handle($list, $price, [
                'variant_id' => $variantId,
                'min_quantity' => (string) ($data['min_quantity'] ?? '1'),
                'amount' => $data['amount'],
                'compare_at_amount' => $data['compare_at_amount'] ?? null,
                'valid_from' => $data['valid_from'] ?? null,
                'valid_to' => $data['valid_to'] ?? null,
            ]);
        } catch (DomainRuleViolation $violation) {
            Notification::make()->danger()->title($violation->getMessage())->send();
            $action->halt();

            throw $violation;
        }

        $action->success();

        return $saved;
    }

    /**
     * @return list<int>
     */
    private function variantIds(): array
    {
        return $this->variantIds ??= PricingLookups::variantIdsOfProduct($this->productId);
    }
}
