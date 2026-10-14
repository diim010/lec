<?php

declare(strict_types=1);

namespace Modules\Pricing\Http\Api\V1\Controllers\Admin;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Modules\Core\Http\Api\CrudController;
use Modules\Pricing\Application\Actions\SavePriceRule;
use Modules\Pricing\Domain\Enums\PriceRuleActionType;
use Modules\Pricing\Domain\Models\PriceList;
use Modules\Pricing\Domain\Models\PriceRule;
use Modules\Pricing\Http\Api\V1\Resources\PriceRuleResource;
use Spatie\QueryBuilder\AllowedFilter;

/** @extends CrudController<PriceRule> */
final class PriceRuleController extends CrudController
{
    protected string $model = PriceRule::class;

    protected string $resource = PriceRuleResource::class;

    protected function filters(): array
    {
        return [
            AllowedFilter::exact('is_active'),
            AllowedFilter::callback('price_list', function (Builder $q, mixed $value): void {
                $q->whereIn('price_list_id', PriceList::query()->whereIn('public_id', array_map('strval', (array) $value))->select('id'));
            }),
        ];
    }

    protected function sorts(): array
    {
        return ['priority', 'name', 'created_at'];
    }

    protected function defaultSort(): string
    {
        return 'priority';
    }

    protected function rules(?Model $record): array
    {
        $required = $record ? 'sometimes' : 'required';
        $isType = fn (PriceRuleActionType ...$types): \Closure => fn (): bool => in_array(request()->input('action.type'), array_map(fn (PriceRuleActionType $t): string => $t->value, $types), true);

        return [
            'price_list_id' => ['nullable', 'string', Rule::exists('pricing_price_lists', 'public_id')->whereNull('deleted_at')],
            'name' => [$required, 'string', 'max:255'],
            'conditions' => ['sometimes', 'array:customer_group_ids,category_ids,brand_ids,product_ids,channel_ids,min_quantity'],
            'conditions.*' => ['nullable'],
            'conditions.customer_group_ids' => ['nullable', 'array', 'max:100'],
            'conditions.category_ids' => ['nullable', 'array', 'max:100'],
            'conditions.brand_ids' => ['nullable', 'array', 'max:100'],
            'conditions.product_ids' => ['nullable', 'array', 'max:100'],
            'conditions.channel_ids' => ['nullable', 'array', 'max:100'],
            'conditions.customer_group_ids.*' => ['integer', 'min:1'],
            'conditions.category_ids.*' => ['integer', 'min:1'],
            'conditions.brand_ids.*' => ['integer', 'min:1'],
            'conditions.product_ids.*' => ['integer', 'min:1'],
            'conditions.channel_ids.*' => ['integer', 'min:1'],
            'conditions.min_quantity' => ['nullable', 'numeric', 'gt:0', 'max:99999999999999'],
            'action' => [$required, 'array:type,value,amounts,tiers'],
            'action.type' => ['required_with:action', Rule::enum(PriceRuleActionType::class)],
            'action.value' => [Rule::requiredIf($isType(PriceRuleActionType::PercentOff)), 'nullable', 'numeric', 'between:0,100'],
            'action.amounts' => [Rule::requiredIf($isType(PriceRuleActionType::FixedOff, PriceRuleActionType::FixedPrice)), 'nullable', 'array', 'max:20'],
            'action.amounts.*' => ['regex:/^\d{1,16}$/'],
            'action.tiers' => [Rule::requiredIf($isType(PriceRuleActionType::TierTable)), 'nullable', 'array', 'max:50'],
            'action.tiers.*.min_qty' => ['required', 'numeric', 'gt:0', 'max:99999999999999'],
            'action.tiers.*.percent' => ['required', 'numeric', 'between:0,100'],
            'priority' => ['sometimes', 'integer', 'between:-32768,32767'],
            'stop_processing' => ['sometimes', 'boolean'],
            'valid_from' => ['nullable', 'date'],
            'valid_to' => ['nullable', 'date', 'after:valid_from'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }

    protected function persist(Model $record, array $data, Request $request): Model
    {
        if (array_key_exists('price_list_id', $data) && $data['price_list_id'] !== null) {
            $data['price_list_id'] = PriceList::query()->where('public_id', $data['price_list_id'])->value('id');
        }

        return SavePriceRule::make()->handle($record->exists ? $record : null, $data);
    }
}
