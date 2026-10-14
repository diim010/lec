<?php

declare(strict_types=1);

namespace Modules\Pricing\Application\Calculation;

use Modules\Pricing\Application\Data\PriceListData;
use Modules\Pricing\Domain\Models\PriceList;

final class PriceListMapper
{
    public static function toData(PriceList $list): PriceListData
    {
        return new PriceListData(
            id: $list->id,
            publicId: $list->public_id,
            code: $list->code,
            type: $list->type,
            currency: $list->currency,
            taxMode: $list->tax_mode,
            parentId: $list->parent_id,
            autoConvert: $list->auto_convert,
            sourcePriceListId: $list->sourcePriceListId(),
            markupPercent: $list->markupPercent(),
            rounding: $list->roundingConfig(),
            priority: $list->priority,
        );
    }
}
