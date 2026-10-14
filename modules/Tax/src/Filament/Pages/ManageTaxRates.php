<?php

declare(strict_types=1);

namespace Modules\Tax\Filament\Pages;

use BackedEnum;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Components\ToggleButtons;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Callout;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\HtmlString;
use Modules\Core\Domain\Exceptions\DomainRuleViolation;
use Modules\Core\Filament\Clusters\SettingsCluster;
use Modules\Core\Filament\Components\TranslatableTabs;
use Modules\Tax\Application\Actions\BuildRateMatrix;
use Modules\Tax\Application\Actions\SaveTaxRate;
use Modules\Tax\Domain\Models\TaxClass;
use Modules\Tax\Domain\Models\TaxRate;
use Modules\Tax\Domain\Models\TaxZone;
use Modules\Tax\Filament\Resources\TaxClasses\TaxClassResource;
use Modules\Tax\Filament\Resources\TaxZones\TaxZoneResource;

/**
 * Zone x class matrix of VAT/sales-tax rates (docs/ux/admin-ia.md §5.10). Rate changes are new dated
 * records: the previous period is closed on the day the new one starts.
 */
final class ManageTaxRates extends Page
{
    protected static ?string $cluster = SettingsCluster::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedTableCells;

    protected static ?int $navigationSort = 9;

    protected static ?string $slug = 'tax-rates';

    protected string $view = 'tax::filament.pages.manage-tax-rates';

    public string $asOf = '';

    public string $search = '';

    public function mount(): void
    {
        $this->asOf = CarbonImmutable::today()->toDateString();
    }

    public static function canAccess(): bool
    {
        return Gate::allows('viewAny', TaxRate::class);
    }

    public static function getNavigationGroup(): string
    {
        return __('tax::navigation.group');
    }

    public static function getNavigationLabel(): string
    {
        return __('tax::rates.matrix_nav');
    }

    public function getTitle(): string
    {
        return __('tax::rates.matrix_title');
    }

    public function getSubheading(): string
    {
        return __('tax::rates.matrix_subheading');
    }

    /**
     * @return array<string, mixed>
     */
    public function matrix(): array
    {
        $asOf = rescue(fn (): CarbonImmutable => CarbonImmutable::parse($this->asOf), CarbonImmutable::today(), false);

        return BuildRateMatrix::make()->handle($asOf, trim($this->search) !== '' ? trim($this->search) : null);
    }

    public function canEdit(): bool
    {
        return Gate::allows('create', TaxRate::class) && Gate::allows('update', new TaxRate);
    }

    /**
     * @return array<int, Action>
     */
    protected function getHeaderActions(): array
    {
        return [
            Action::make('addZone')->label(__('tax::rates.add_zone'))->icon(Heroicon::OutlinedMap)->color('gray')
                ->url(fn (): string => TaxZoneResource::getUrl('create'))
                ->visible(fn (): bool => Gate::allows('create', TaxZone::class)),
            Action::make('addClass')->label(__('tax::rates.add_class'))->icon(Heroicon::OutlinedTag)->color('gray')
                ->url(fn (): string => TaxClassResource::getUrl())
                ->visible(fn (): bool => Gate::allows('create', TaxClass::class)),
        ];
    }

    public function editRateAction(): Action
    {
        return Action::make('editRate')
            ->slideOver()
            ->modalWidth('2xl')
            ->modalHeading(fn (array $arguments): string => $this->cellHeading($arguments))
            ->modalSubmitActionLabel(__('tax::rates.save'))
            ->modalSubmitAction(fn (Action $action): Action|false => $this->canEdit() ? $action : false)
            ->fillForm(fn (array $arguments): array => $this->cellDefaults($arguments))
            ->schema([
                Hidden::make('zone_id'),
                Hidden::make('class_id'),
                Hidden::make('rate_id'),
                Callout::make(__('tax::rates.callout.heading'))->description(__('tax::rates.callout.description'))->info(),
                ToggleButtons::make('mode')->label(__('tax::rates.mode'))->inline()
                    ->options(['new' => __('tax::rates.mode_new'), 'correct' => __('tax::rates.mode_correct')])
                    ->default('new')->live()
                    ->visible(fn (Get $get): bool => filled($get('rate_id'))),
                TextInput::make('rate')->label(__('tax::rates.rate'))->numeric()->required()->minValue(0)->maxValue(100)->step('0.0001')->suffix('%')
                    ->rule('decimal:0,4'),
                DatePicker::make('valid_from')->label(__('tax::rates.valid_from'))->native(false)->required()->live()
                    ->rule(fn (Get $get): \Closure => function (string $attribute, mixed $value, \Closure $fail) use ($get): void {
                        $current = filled($get('rate_id')) ? TaxRate::query()->find($get('rate_id')) : null;
                        if ($current !== null && ($get('mode') ?? 'new') === 'new' && ! CarbonImmutable::parse($value)->greaterThan($current->valid_from)) {
                            $fail(__('tax::rates.must_start_after', ['date' => $current->valid_from->toDateString()]));
                        }
                    }),
                DatePicker::make('valid_to')->label(__('tax::rates.valid_to'))->native(false)->after('valid_from')
                    ->helperText(__('tax::rates.valid_to_hint')),
                Toggle::make('is_compound')->label(__('tax::rates.is_compound'))->helperText(__('tax::rates.is_compound_hint')),
                TextInput::make('priority')->label(__('tax::fields.priority'))->numeric()->integer()->default(0)->minValue(0)->maxValue(32767)
                    ->helperText(__('tax::rates.priority_hint')),
                Section::make(__('tax::rates.advanced'))->collapsed()->compact()->schema([
                    TextInput::make('code')->label(__('tax::fields.code'))->maxLength(64)->alphaDash()
                        ->unique('tax_rates', 'code', ignorable: fn (Get $get): ?TaxRate => filled($get('rate_id')) && $get('mode') === 'correct' ? TaxRate::query()->find($get('rate_id')) : null)
                        ->helperText(__('tax::rates.code_hint')),
                    TextInput::make('external_code')->label(__('tax::rates.external_code'))->maxLength(64)->helperText(__('tax::rates.external_code_hint')),
                    TranslatableTabs::make('name_translations')->fields(fn (string $locale, bool $isDefault) => [
                        TextInput::make("name.{$locale}")->label(__('tax::rates.printed_name'))->maxLength(150),
                    ]),
                ]),
                Section::make(__('tax::rates.history'))->collapsible()->compact()->schema([
                    Text::make(fn (Get $get): HtmlString => $this->historyHtml((int) $get('zone_id'), (int) $get('class_id'))),
                ]),
            ])
            ->action(function (array $data, Action $action): void {
                Gate::authorize('create', TaxRate::class);

                try {
                    $this->saveCell($data);
                } catch (DomainRuleViolation $e) {
                    Notification::make()->danger()->title($e->getMessage())->send();
                    $action->halt();

                    return;
                }

                Notification::make()->success()->title(__('tax::rates.saved'))->send();
            });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function saveCell(array $data): void
    {
        $payload = [
            'rate' => $data['rate'],
            'valid_from' => $data['valid_from'],
            'valid_to' => $data['valid_to'] ?? null,
            'is_compound' => (bool) ($data['is_compound'] ?? false),
            'priority' => (int) ($data['priority'] ?? 0),
            'external_code' => $data['external_code'] ?? null,
        ];

        $existing = filled($data['rate_id'] ?? null) ? TaxRate::query()->findOrFail($data['rate_id']) : null;

        if ($existing !== null && ($data['mode'] ?? 'new') === 'correct') {
            Gate::authorize('update', $existing);

            SaveTaxRate::make()->handle($existing, [...$payload, 'code' => filled($data['code'] ?? null) ? $data['code'] : $existing->code, 'name' => $this->filledNames($data) ?: $existing->getTranslations('name')]);

            return;
        }

        SaveTaxRate::make()->handle(null, [
            ...$payload,
            'zone_id' => (int) $data['zone_id'],
            'class_id' => (int) $data['class_id'],
            'code' => $data['code'] ?? null,
            'name' => $this->filledNames($data),
        ], closePredecessor: true);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, string>
     */
    private function filledNames(array $data): array
    {
        return array_filter((array) ($data['name'] ?? []), fn (mixed $name): bool => filled($name));
    }

    /**
     * @param  array<string, mixed>  $arguments
     * @return array<string, mixed>
     */
    private function cellDefaults(array $arguments): array
    {
        $zoneId = (int) ($arguments['zone'] ?? 0);
        $classId = (int) ($arguments['class'] ?? 0);
        $rate = isset($arguments['rate']) ? TaxRate::query()->find((int) $arguments['rate']) : null;

        if ($rate === null) {
            return ['zone_id' => $zoneId, 'class_id' => $classId, 'mode' => 'new', 'valid_from' => $this->asOf, 'priority' => 0, 'is_compound' => false];
        }

        return [
            'zone_id' => $zoneId,
            'class_id' => $classId,
            'rate_id' => $rate->id,
            'mode' => 'new',
            'rate' => (string) $rate->rate,
            'valid_from' => max($this->asOf, $rate->valid_from->addDay()->toDateString()),
            'valid_to' => null,
            'is_compound' => $rate->is_compound,
            'priority' => $rate->priority,
            'external_code' => $rate->external_code,
            'code' => null,
            'name' => [],
        ];
    }

    /**
     * @param  array<string, mixed>  $arguments
     */
    private function cellHeading(array $arguments): string
    {
        $zone = TaxZone::query()->find((int) ($arguments['zone'] ?? 0));
        $class = TaxClass::query()->find((int) ($arguments['class'] ?? 0));

        return __('tax::rates.cell_heading', [
            'zone' => (string) $zone?->getTranslation('name', app()->getLocale()),
            'class' => (string) $class?->getTranslation('name', app()->getLocale()),
        ]);
    }

    private function historyHtml(int $zoneId, int $classId): HtmlString
    {
        $rates = TaxRate::query()->where('zone_id', $zoneId)->where('class_id', $classId)->orderByDesc('valid_from')->orderBy('priority')->get();

        return new HtmlString(view('tax::filament.partials.rate-history', ['rates' => $rates])->render());
    }
}
