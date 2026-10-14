<?php

declare(strict_types=1);

namespace Modules\Catalog\Filament\Actions;

use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Components\Callout;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Html;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Wizard\Step;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\HtmlString;
use Modules\Catalog\Application\Actions\GenerateVariants;
use Modules\Catalog\Application\Data\OptionDefinition;
use Modules\Catalog\Application\Data\PlannedVariant;
use Modules\Catalog\Application\Data\VariantGenerationOptions;
use Modules\Catalog\Application\Data\VariantPlan;
use Modules\Catalog\Domain\Enums\ProductType;
use Modules\Catalog\Domain\Enums\VariantPlanStatus;
use Modules\Catalog\Domain\Exceptions\CatalogRuleViolation;
use Modules\Catalog\Domain\Models\Product;
use Modules\Catalog\Domain\Models\ProductVariant;
use Modules\Catalog\Filament\Support\SkuTemplatePreview;
use Modules\Catalog\Infrastructure\ProductOptionLoader;

/**
 * "Generate variants": step 1 settings (SKU template, activate, deactivate orphans), step 2 a dry-run
 * preview with counts (new / exists / excluded by a rule) and a combinations table; submitting
 * creates only the missing variants through GenerateVariants (idempotent).
 */
final class GenerateVariantsAction extends Action
{
    private const PREVIEW_ROWS = 300;

    public static function getDefaultName(): string
    {
        return 'generateVariants';
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this
            ->label(__('catalog::variants_ui.generate.action'))
            ->icon(Heroicon::OutlinedSparkles)
            ->modalWidth(Width::FiveExtraLarge)
            ->modalHeading(__('catalog::variants_ui.generate.heading'))
            ->modalSubmitActionLabel(__('catalog::variants_ui.generate.submit'))
            ->authorize(fn (mixed $livewire, ?Model $record = null): bool => Gate::allows('update', self::owner($livewire, $record)) && Gate::allows('create', ProductVariant::class))
            ->visible(fn (mixed $livewire, ?Model $record = null): bool => self::owner($livewire, $record)->type === ProductType::Configurable)
            ->steps([
                Step::make(__('catalog::variants_ui.generate.step_settings'))
                    ->icon(Heroicon::OutlinedCog6Tooth)
                    ->schema([
                        TextInput::make('sku_template')
                            ->label(__('catalog::variants_ui.generate.sku_template'))
                            ->default('{SKU}-{values}')
                            ->required()
                            ->maxLength(64)
                            ->live(onBlur: true)
                            ->helperText(fn (mixed $livewire, ?Model $record = null): string => __('catalog::variants_ui.generate.sku_hint', ['tokens' => self::tokens(self::owner($livewire, $record))])),
                        Toggle::make('activate')->label(__('catalog::variants_ui.generate.activate'))->default(true)->live(),
                        Toggle::make('deactivate_orphans')
                            ->label(__('catalog::variants_ui.generate.deactivate_orphans'))
                            ->helperText(__('catalog::variants_ui.generate.deactivate_orphans_hint'))
                            ->default(false)
                            ->live(),
                    ]),
                Step::make(__('catalog::variants_ui.generate.step_preview'))
                    ->icon(Heroicon::OutlinedEye)
                    ->schema([Group::make(fn (Get $get, mixed $livewire, ?Model $record = null): array => self::previewComponents(self::owner($livewire, $record), $get))]),
            ])
            ->action(function (array $data, mixed $livewire, ?Model $record = null): void {
                $record = self::owner($livewire, $record);

                try {
                    $plan = GenerateVariants::make()->handle($record, self::generationOptions($data, dryRun: false));
                } catch (CatalogRuleViolation $violation) {
                    Notification::make()->danger()->title(__('catalog::variants_ui.generate.failed'))->body($violation->getMessage())->persistent()->send();

                    return;
                }

                Notification::make()
                    ->success()
                    ->title(__('catalog::variants_ui.generate.done', ['count' => count($plan->createdVariantIds)]))
                    ->body(__('catalog::variants_ui.generate.done_details', [
                        'exists' => $plan->count(VariantPlanStatus::Exists),
                        'excluded' => $plan->count(VariantPlanStatus::Excluded),
                        'orphans' => ($data['deactivate_orphans'] ?? false) ? count($plan->orphanVariantIds) : 0,
                    ]))
                    ->send();
            });
    }

    private static function owner(mixed $livewire, ?Model $record): Product
    {
        $owner = $livewire instanceof RelationManager ? $livewire->getOwnerRecord() : $record;

        return $owner instanceof Product ? $owner : throw new \LogicException('GenerateVariantsAction must run on a product.');
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private static function generationOptions(array $data, bool $dryRun): VariantGenerationOptions
    {
        return new VariantGenerationOptions(
            skuTemplate: (string) (($data['sku_template'] ?? '') ?: '{SKU}-{values}'),
            activate: (bool) ($data['activate'] ?? true),
            dryRun: $dryRun,
            deactivateOrphans: (bool) ($data['deactivate_orphans'] ?? false),
        );
    }

    /**
     * @return list<OptionDefinition>
     */
    private static function variantOptions(Product $product): array
    {
        return array_values(array_filter(
            app(ProductOptionLoader::class)->options(Product::query()->findOrFail($product->id)),
            fn (OptionDefinition $o): bool => $o->affectsVariant && $o->values !== [],
        ));
    }

    private static function tokens(Product $product): string
    {
        $codes = array_map(fn (OptionDefinition $o): string => '{'.$o->code.'}', self::variantOptions($product));

        return implode(' ', ['{SKU}', '{values}', '{#}', ...$codes]);
    }

    /**
     * @return list<Component>
     */
    private static function previewComponents(Product $product, Get $get): array
    {
        $data = [
            'sku_template' => $get('sku_template'),
            'activate' => $get('activate'),
            'deactivate_orphans' => $get('deactivate_orphans'),
        ];

        try {
            $plan = GenerateVariants::make()->handle(Product::query()->findOrFail($product->id), self::generationOptions($data, dryRun: true));
        } catch (CatalogRuleViolation $violation) {
            return [Callout::make(__('catalog::variants_ui.generate.cannot_generate'))->description($violation->getMessage())->danger()];
        }

        return [
            Callout::make(__('catalog::variants_ui.generate.summary', [
                'new' => $plan->count(VariantPlanStatus::New),
                'excluded' => $plan->count(VariantPlanStatus::Excluded),
                'exists' => $plan->count(VariantPlanStatus::Exists),
            ]))
                ->description(self::orphanNote($plan, (bool) ($data['deactivate_orphans'] ?? false)))
                ->color($plan->count(VariantPlanStatus::New) > 0 ? 'success' : 'gray')
                ->icon($plan->count(VariantPlanStatus::New) > 0 ? Heroicon::OutlinedSparkles : Heroicon::OutlinedCheckCircle),
            Html::make(fn (): HtmlString => self::combinationsTable($product, $plan, $data)),
        ];
    }

    private static function orphanNote(VariantPlan $plan, bool $deactivate): ?string
    {
        if ($plan->orphanVariantIds === []) {
            return null;
        }

        return __($deactivate ? 'catalog::variants_ui.generate.orphans_deactivate' : 'catalog::variants_ui.generate.orphans_keep', ['count' => count($plan->orphanVariantIds)]);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private static function combinationsTable(Product $product, VariantPlan $plan, array $data): HtmlString
    {
        $variantOptions = self::variantOptions($product);
        $template = (string) (($data['sku_template'] ?? '') ?: '{SKU}-{values}');
        $number = (int) ProductVariant::query()->where('product_id', $product->id)->max('position');

        $rows = '';
        foreach (array_slice($plan->combinations, 0, self::PREVIEW_ROWS) as $combination) {
            $rows .= self::combinationRow($product, $combination, $variantOptions, $template, $combination->status === VariantPlanStatus::New ? ++$number : $number);
        }

        $more = count($plan->combinations) - self::PREVIEW_ROWS;

        $head = '<th class="fi-ta-header-cell" style="padding:.5rem .75rem;text-align:start">'.e(__('catalog::variants_ui.fields.combination')).'</th>'
            .'<th class="fi-ta-header-cell" style="padding:.5rem .75rem;text-align:start">'.e(__('catalog::variants_ui.fields.sku')).'</th>'
            .'<th class="fi-ta-header-cell" style="padding:.5rem .75rem;text-align:start">'.e(__('catalog::variants_ui.generate.status')).'</th>';

        return new HtmlString(
            '<div class="fi-ta-ctn" style="max-height:22rem;overflow:auto"><table class="fi-ta-table"><thead><tr>'.$head.'</tr></thead><tbody>'.$rows.'</tbody></table></div>'
            .($more > 0 ? '<p style="margin-top:.5rem;opacity:.7;font-size:.85rem">'.e(__('catalog::variants_ui.generate.more_rows', ['count' => $more])).'</p>' : ''),
        );
    }

    /**
     * @param  list<OptionDefinition>  $variantOptions
     */
    private static function combinationRow(Product $product, PlannedVariant $combination, array $variantOptions, string $template, int $number): string
    {
        $sku = $combination->status === VariantPlanStatus::New
            ? SkuTemplatePreview::render($product, $combination, $variantOptions, $template, $number)
            : ($combination->sku ?? '—');

        $badge = Blade::render(
            '<x-filament::badge :color="$color" :icon="$icon" size="sm">{{ $label }}</x-filament::badge>',
            ['color' => $combination->status->getColor(), 'icon' => $combination->status->getIcon(), 'label' => $combination->status->getLabel()],
        );
        $reason = $combination->status === VariantPlanStatus::Excluded && filled($combination->reason)
            ? '<div style="font-size:.75rem;opacity:.7;margin-top:.25rem">'.e((string) $combination->reason).'</div>'
            : '';

        return '<tr class="fi-ta-row">'
            .'<td class="fi-ta-cell" style="padding:.5rem .75rem">'.e($combination->label).'</td>'
            .'<td class="fi-ta-cell" style="padding:.5rem .75rem;font-family:ui-monospace,monospace">'.e($sku).'</td>'
            .'<td class="fi-ta-cell" style="padding:.5rem .75rem">'.$badge.$reason.'</td>'
            .'</tr>';
    }
}
