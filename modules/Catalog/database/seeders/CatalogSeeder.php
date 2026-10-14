<?php

declare(strict_types=1);

namespace Modules\Catalog\Database\Seeders;

use Illuminate\Database\Seeder;
use Modules\Catalog\Application\Actions\ChangeProductStatus;
use Modules\Catalog\Application\Actions\GenerateVariants;
use Modules\Catalog\Application\Actions\SaveOptionRule;
use Modules\Catalog\Application\Actions\SaveProduct;
use Modules\Catalog\Application\Actions\SyncProductOptions;
use Modules\Catalog\Application\Data\VariantGenerationOptions;
use Modules\Catalog\Domain\Enums\AttributeType;
use Modules\Catalog\Domain\Enums\OptionRuleType;
use Modules\Catalog\Domain\Enums\OptionType;
use Modules\Catalog\Domain\Enums\PriceModifierType;
use Modules\Catalog\Domain\Enums\ProductStatus;
use Modules\Catalog\Domain\Enums\ProductType;
use Modules\Catalog\Domain\Models\Attribute;
use Modules\Catalog\Domain\Models\AttributeSet;
use Modules\Catalog\Domain\Models\Brand;
use Modules\Catalog\Domain\Models\Category;
use Modules\Catalog\Domain\Models\Option;
use Modules\Catalog\Domain\Models\OptionValue;
use Modules\Catalog\Domain\Models\Product;
use Modules\Core\Domain\Contracts\CurrencyProvider;

/**
 * Idempotent. The option library (Color, Size, Material, Engraving) is reference data and always
 * seeded; categories, brands, a configurable T-shirt with variants and rules, and ~30 simple
 * products are demo data for local and testing environments only.
 */
final class CatalogSeeder extends Seeder
{
    public function run(): void
    {
        activity()->withoutLogging(function (): void {
            $options = $this->seedOptions();

            if (! app()->environment(['local', 'testing'])) {
                return;
            }

            $categories = $this->seedCategories();
            $brands = $this->seedBrands();
            $attributeSet = $this->seedAttributes();

            $this->seedTshirt($options, $categories, $brands, $attributeSet);
            $this->seedSimpleProducts($categories, $brands);
        });
    }

    /**
     * @return array<string, Option>
     */
    private function seedOptions(): array
    {
        $base = app(CurrencyProvider::class)->base();

        $color = $this->option('color', ['ru' => 'Цвет', 'en' => 'Color'], OptionType::Swatch, [], 10, [
            ['red', ['ru' => 'Красный', 'en' => 'Red'], '#dc2626', 'RED'],
            ['blue', ['ru' => 'Синий', 'en' => 'Blue'], '#2563eb', 'BLU'],
            ['black', ['ru' => 'Чёрный', 'en' => 'Black'], '#111827', 'BLK'],
            ['white', ['ru' => 'Белый', 'en' => 'White'], '#f9fafb', 'WHT'],
        ]);

        $size = $this->option('size', ['ru' => 'Размер', 'en' => 'Size'], OptionType::Select, [], 20, [
            ['s', ['ru' => 'S', 'en' => 'S'], null, 'S'],
            ['m', ['ru' => 'M', 'en' => 'M'], null, 'M'],
            ['l', ['ru' => 'L', 'en' => 'L'], null, 'L'],
            ['xl', ['ru' => 'XL', 'en' => 'XL'], null, 'XL', [PriceModifierType::Fixed, [$base => 20000], null]],
        ]);

        $material = $this->option('material', ['ru' => 'Материал', 'en' => 'Material'], OptionType::Radio, [], 30, [
            ['cotton', ['ru' => 'Хлопок', 'en' => 'Cotton'], null, 'COT'],
            ['organic', ['ru' => 'Органический хлопок', 'en' => 'Organic cotton'], null, 'ORG', [PriceModifierType::Percent, null, '10']],
        ]);

        $engraving = $this->option('engraving', ['ru' => 'Гравировка', 'en' => 'Engraving'], OptionType::Text, ['max_length' => 20], 40, []);

        return ['color' => $color, 'size' => $size, 'material' => $material, 'engraving' => $engraving];
    }

    /**
     * @param  array<string, string>  $name
     * @param  array<string, mixed>  $config
     * @param  list<array{0: string, 1: array<string, string>, 2: ?string, 3: ?string, 4?: array{0: PriceModifierType, 1: ?array<string, int>, 2: ?string}}>  $values
     */
    private function option(string $code, array $name, OptionType $type, array $config, int $sort, array $values): Option
    {
        $option = Option::query()->firstOrCreate(['code' => $code], ['name' => $name, 'type' => $type, 'config' => $config, 'sort' => $sort]);

        foreach ($values as $position => $row) {
            [$valueCode, $label, $swatch, $suffix] = $row;
            [$modifier, $amounts, $percent] = $row[4] ?? [PriceModifierType::None, null, null];

            OptionValue::query()->firstOrCreate(['option_id' => $option->id, 'code' => $valueCode], [
                'label' => $label,
                'swatch' => $swatch,
                'sku_suffix' => $suffix,
                'price_modifier_type' => $modifier,
                'price_modifier_amounts' => $amounts,
                'price_modifier_percent' => $percent,
                'sort' => $position,
            ]);
        }

        return $option;
    }

    /**
     * @return array<string, Category>
     */
    private function seedCategories(): array
    {
        $tree = [
            ['clothing', 'Одежда', 'Clothing', null, 1],
            ['men', 'Мужское', 'Men', 'clothing', 1],
            ['men-tshirts', 'Футболки', 'T-shirts', 'men', 1],
            ['men-hoodies', 'Худи', 'Hoodies', 'men', 2],
            ['women', 'Женское', 'Women', 'clothing', 2],
            ['women-tshirts', 'Футболки', 'T-shirts', 'women', 1],
            ['women-dresses', 'Платья', 'Dresses', 'women', 2],
            ['accessories', 'Аксессуары', 'Accessories', null, 2],
            ['bags', 'Сумки', 'Bags', 'accessories', 1],
            ['caps', 'Кепки', 'Caps', 'accessories', 2],
            ['home', 'Дом', 'Home', null, 3],
            ['mugs', 'Кружки', 'Mugs', 'home', 1],
            ['posters', 'Постеры', 'Posters', 'home', 2],
        ];

        $categories = [];
        foreach ($tree as [$key, $ru, $en, $parent, $position]) {
            $parentId = $parent === null ? null : $categories[$parent]->id;

            $categories[$key] = Category::query()
                ->where('parent_id', $parentId)
                ->whereRaw("name->>'ru' = ?", [$ru])
                ->first()
                ?? Category::query()->create([
                    'parent_id' => $parentId,
                    'position' => $position,
                    'name' => ['ru' => $ru, 'en' => $en],
                    'slug' => ['ru' => str($ru)->slug('-', 'ru')->toString() ?: $key, 'en' => str($en)->slug()->toString()],
                ]);
        }

        return $categories;
    }

    /**
     * @return array<string, Brand>
     */
    private function seedBrands(): array
    {
        $brands = [];
        foreach ([
            ['nordwear', 'NordWear', 'Скандинавский минимализм и плотный хлопок.', 'Scandinavian minimalism and heavyweight cotton.'],
            ['urbanfit', 'UrbanFit', 'Городская одежда на каждый день.', 'Everyday city wear.'],
            ['homeland', 'Homeland', 'Аксессуары и товары для дома.', 'Accessories and home goods.'],
        ] as [$code, $name, $ru, $en]) {
            $brands[$code] = Brand::query()->firstOrCreate(['code' => $code], [
                'name' => ['ru' => $name, 'en' => $name],
                'slug' => ['ru' => $code, 'en' => $code],
                'description' => ['ru' => $ru, 'en' => $en],
            ]);
        }

        return $brands;
    }

    private function seedAttributes(): AttributeSet
    {
        $composition = Attribute::query()->firstOrCreate(['code' => 'composition'], [
            'name' => ['ru' => 'Состав', 'en' => 'Composition'], 'type' => AttributeType::Text, 'is_translatable' => true, 'sort' => 10,
        ]);

        $country = Attribute::query()->firstOrCreate(['code' => 'country'], [
            'name' => ['ru' => 'Страна производства', 'en' => 'Country of origin'], 'type' => AttributeType::Select, 'is_filterable' => true, 'is_visible_on_storefront' => true, 'sort' => 20,
        ]);
        foreach ([['ru', 'Россия', 'Russia'], ['tr', 'Турция', 'Turkey'], ['pt', 'Португалия', 'Portugal']] as $position => [$code, $ru, $en]) {
            $country->options()->firstOrCreate(['code' => $code], ['label' => ['ru' => $ru, 'en' => $en], 'sort' => $position]);
        }

        $set = AttributeSet::query()->firstOrCreate(['code' => 'apparel'], ['name' => ['ru' => 'Одежда', 'en' => 'Apparel']]);
        if (! $set->attributes()->exists()) {
            $set->attributes()->sync([
                $composition->id => ['group_code' => 'general', 'is_required' => false, 'sort' => 0],
                $country->id => ['group_code' => 'general', 'is_required' => false, 'sort' => 1],
            ]);
        }

        return $set;
    }

    /**
     * @param  array<string, Option>  $options
     * @param  array<string, Category>  $categories
     * @param  array<string, Brand>  $brands
     */
    private function seedTshirt(array $options, array $categories, array $brands, AttributeSet $set): void
    {
        if (Product::query()->where('sku', 'TSH-CLASSIC')->exists()) {
            return;
        }

        $product = SaveProduct::make()->handle(null, [
            'type' => ProductType::Configurable,
            'sku' => 'TSH-CLASSIC',
            'name' => ['ru' => 'Классическая футболка', 'en' => 'Classic T-shirt'],
            'short_description' => ['ru' => 'Плотный хлопок, свободный крой.', 'en' => 'Heavyweight cotton, relaxed fit.'],
            'brand_id' => $brands['nordwear']->id,
            'attribute_set_id' => $set->id,
            'attributes' => ['composition' => ['ru' => '100% хлопок', 'en' => '100% cotton'], 'country' => 'pt'],
            'weight_grams' => 220,
        ], [$categories['men-tshirts']->id, $categories['women-tshirts']->id]);

        $sync = [];
        foreach (['color' => [true, true], 'size' => [true, true], 'material' => [false, false], 'engraving' => [false, false]] as $code => [$required, $variant]) {
            $sync[] = ['option_id' => $options[$code]->id, 'is_required' => $required, 'affects_variant' => $variant];
        }
        SyncProductOptions::make()->handle($product, $sync);

        $messages = ['ru' => 'Белая футболка недоступна в размере XL.', 'en' => 'The white T-shirt is not available in XL.'];
        SaveOptionRule::make()->handle($product, [
            'type' => OptionRuleType::Excludes,
            'condition' => ['option' => 'color', 'in' => ['white']],
            'target' => ['option' => 'size', 'values' => ['xl']],
            'message' => $messages,
            'priority' => 0,
        ]);
        SaveOptionRule::make()->handle($product, [
            'type' => OptionRuleType::ShowsIf,
            'condition' => ['option' => 'material', 'in' => ['organic']],
            'target' => ['option' => 'engraving'],
            'message' => ['ru' => 'Гравировка доступна только для органического хлопка.', 'en' => 'Engraving is only available on organic cotton.'],
            'priority' => 1,
        ]);

        GenerateVariants::make()->handle($product->refresh(), new VariantGenerationOptions(skuTemplate: '{SKU}-{color}-{size}'));
        ChangeProductStatus::make()->handle($product->refresh(), ProductStatus::Active);
    }

    /**
     * @param  array<string, Category>  $categories
     * @param  array<string, Brand>  $brands
     */
    private function seedSimpleProducts(array $categories, array $brands): void
    {
        $leaves = ['men-hoodies', 'women-dresses', 'bags', 'caps', 'mugs', 'posters'];
        $brandKeys = array_keys($brands);

        $items = [
            ['Худи с капюшоном', 'Hooded sweatshirt'], ['Худи оверсайз', 'Oversize hoodie'], ['Платье миди', 'Midi dress'],
            ['Платье-рубашка', 'Shirt dress'], ['Тканевая сумка', 'Canvas tote bag'], ['Рюкзак городской', 'City backpack'],
            ['Сумка через плечо', 'Crossbody bag'], ['Кепка с логотипом', 'Logo cap'], ['Бейсболка классическая', 'Classic baseball cap'],
            ['Панама летняя', 'Summer bucket hat'], ['Кружка керамическая', 'Ceramic mug'], ['Кружка-термос', 'Travel mug'],
            ['Кружка с принтом', 'Printed mug'], ['Набор кружек', 'Mug set'], ['Постер «Горы»', 'Mountains poster'],
            ['Постер «Город»', 'City poster'], ['Постер «Океан»', 'Ocean poster'], ['Постер «Лес»', 'Forest poster'],
            ['Худи на молнии', 'Zip hoodie'], ['Худи флисовое', 'Fleece hoodie'], ['Платье вечернее', 'Evening dress'],
            ['Платье трикотажное', 'Knit dress'], ['Сумка шоппер', 'Shopper bag'], ['Поясная сумка', 'Belt bag'],
            ['Кепка тракер', 'Trucker cap'], ['Шапка бини', 'Beanie'], ['Кружка эмалированная', 'Enamel mug'],
            ['Постер в раме', 'Framed poster'], ['Худи базовое', 'Basic hoodie'], ['Платье льняное', 'Linen dress'],
        ];

        foreach ($items as $index => [$ru, $en]) {
            $sku = sprintf('SIM-%03d', $index + 1);
            if (Product::query()->where('sku', $sku)->exists()) {
                continue;
            }

            $category = $categories[$leaves[$index % count($leaves)]];
            $product = SaveProduct::make()->handle(null, [
                'type' => ProductType::Simple,
                'sku' => $sku,
                'name' => ['ru' => $ru, 'en' => $en],
                'brand_id' => $brands[$brandKeys[$index % count($brandKeys)]]->id,
                'weight_grams' => 100 + ($index * 37) % 900,
            ], [$category->id]);

            $status = match (true) {
                $index % 10 === 7 => ProductStatus::Archived,
                $index % 10 === 3 => ProductStatus::Draft,
                default => ProductStatus::Active,
            };
            if ($status !== ProductStatus::Draft) {
                ChangeProductStatus::make()->handle($product, $status);
            }
        }
    }
}
