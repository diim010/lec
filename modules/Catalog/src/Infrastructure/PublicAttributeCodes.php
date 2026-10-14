<?php

declare(strict_types=1);

namespace Modules\Catalog\Infrastructure;

use Modules\Catalog\Domain\Models\Attribute;

/**
 * Codes of attributes the public store API may expose. Scoped per request: one query for a whole list.
 */
final class PublicAttributeCodes
{
    /** @var list<string>|null */
    private ?array $codes = null;

    /**
     * @return list<string>
     */
    public function all(): array
    {
        return $this->codes ??= Attribute::query()->where('is_visible_on_storefront', true)->pluck('code')->all();
    }
}
