<?php

declare(strict_types=1);

namespace Modules\Tax\Domain\Contracts;

use Modules\Tax\Application\Data\TaxClassData;

/**
 * Public read API for tax classes (used by Catalog to assign a tax class to products).
 */
interface TaxClassDirectory
{
    public function find(int $id): ?TaxClassData;

    public function findByCode(string $code): ?TaxClassData;

    public function default(): ?TaxClassData;

    /**
     * Active classes for selects: id => localized name.
     *
     * @return array<int, string>
     */
    public function options(): array;
}
