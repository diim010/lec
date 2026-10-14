<?php

declare(strict_types=1);

namespace Modules\Catalog\Filament\Resources\Products\Pages;

use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Filament\Support\Exceptions\Halt;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Modules\Catalog\Application\Actions\ChangeProductStatus;
use Modules\Catalog\Application\Actions\SaveProduct;
use Modules\Catalog\Domain\Enums\ProductStatus;
use Modules\Catalog\Domain\Models\Product;
use Modules\Catalog\Filament\Actions\ConfiguratorPreviewAction;
use Modules\Catalog\Filament\Resources\Products\ProductResource;
use Modules\Catalog\Filament\Support\CatalogLookups;
use Modules\Catalog\Filament\Support\ChangesProductStatus;
use Modules\Catalog\Filament\Support\ProductFormData;
use Modules\Catalog\Filament\Support\ProductOptionsState;
use Modules\Core\Domain\Exceptions\DomainRuleViolation;

final class EditProduct extends EditRecord
{
    protected static string $resource = ProductResource::class;

    public function getSubheading(): ?string
    {
        $product = $this->getRecord();

        return $product instanceof Product ? $product->sku.' · '.$product->type->getLabel() : null;
    }

    public function hasCombinedRelationManagerTabsWithContent(): bool
    {
        return true;
    }

    public function getContentTabLabel(): string
    {
        return __('catalog::products_ui.tabs.card');
    }

    public function getContentTabIcon(): Heroicon
    {
        return Heroicon::OutlinedPencilSquare;
    }

    protected function getHeaderActions(): array
    {
        return [
            ConfiguratorPreviewAction::make()->visible(fn (Product $record): bool => $record->type->supportsOptions()),
            Action::make('publish')
                ->label(__('catalog::products_ui.actions.publish'))
                ->icon(Heroicon::OutlinedCheckCircle)
                ->color('success')
                ->authorize(fn (Product $record): bool => auth()->user()?->can('publish', $record) ?? false)
                ->visible(fn (Product $record): bool => $record->status !== ProductStatus::Active)
                ->action(function (Product $record): void {
                    ChangesProductStatus::apply([$record], ProductStatus::Active);
                    $this->refreshStatus();
                }),
            ActionGroup::make([
                Action::make('unpublish')
                    ->label(__('catalog::products_ui.actions.unpublish'))
                    ->icon(Heroicon::OutlinedPencilSquare)
                    ->authorize(fn (Product $record): bool => auth()->user()?->can('update', $record) ?? false)
                    ->visible(fn (Product $record): bool => $record->status === ProductStatus::Active)
                    ->action(function (Product $record): void {
                        ChangesProductStatus::apply([$record], ProductStatus::Draft);
                        $this->refreshStatus();
                    }),
                Action::make('archive')
                    ->label(__('catalog::products_ui.actions.archive'))
                    ->icon(Heroicon::OutlinedArchiveBox)
                    ->color('danger')
                    ->authorize(fn (Product $record): bool => auth()->user()?->can('update', $record) ?? false)
                    ->visible(fn (Product $record): bool => $record->status !== ProductStatus::Archived)
                    ->requiresConfirmation()
                    ->modalIcon(Heroicon::OutlinedExclamationTriangle)
                    ->modalHeading(fn (Product $record): string => __('catalog::products_ui.confirm.archive_heading', ['name' => CatalogLookups::translated($record, 'name')]))
                    ->modalDescription(__('catalog::products_ui.confirm.archive_description'))
                    ->modalSubmitActionLabel(__('catalog::products_ui.actions.archive'))
                    ->action(function (Product $record): void {
                        ChangesProductStatus::apply([$record], ProductStatus::Archived);
                        $this->refreshStatus();
                    }),
                DeleteAction::make(),
            ])->icon(Heroicon::OutlinedEllipsisVertical)->label(__('catalog::products_ui.actions.more')),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeFill(array $data): array
    {
        $product = $this->getRecord();

        return $product instanceof Product ? ProductFormData::fill($product, $data) : $data;
    }

    /**
     * Saves through the domain actions, all or nothing: product + categories (SaveProduct), options
     * (SyncProductOptions), rules (SaveOptionRule) and the status change (ChangeProductStatus).
     *
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        /** @var Product $record */
        $split = ProductFormData::split($data, $record);

        try {
            return DB::transaction(function () use ($record, $split): Product {
                $product = SaveProduct::make()->handle($record, $split['attributes'], $split['categories']);
                ProductOptionsState::persist($product, $split['rest']);

                if ($split['status'] !== null && $split['status'] !== $product->status) {
                    ChangeProductStatus::make()->handle($product, $split['status']);
                }

                $product->increment('lock_version');

                return $product;
            });
        } catch (DomainRuleViolation $violation) {
            Notification::make()->danger()->title(__('catalog::products_ui.notifications.save_failed'))->body($violation->getMessage())->persistent()->send();

            throw new Halt;
        }
    }

    protected function afterSave(): void
    {
        $this->getRecord()->refresh();
        $this->fillForm();
    }

    private function refreshStatus(): void
    {
        $this->getRecord()->refresh();
        $this->refreshFormData(['status', 'published_at']);
    }
}
