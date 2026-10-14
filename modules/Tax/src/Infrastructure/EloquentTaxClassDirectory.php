<?php

declare(strict_types=1);

namespace Modules\Tax\Infrastructure;

use Modules\Tax\Application\Data\TaxClassData;
use Modules\Tax\Domain\Contracts\TaxClassDirectory;
use Modules\Tax\Domain\Models\TaxClass;

final class EloquentTaxClassDirectory implements TaxClassDirectory
{
    public function find(int $id): ?TaxClassData
    {
        return $this->map(TaxClass::query()->where('is_active', true)->find($id));
    }

    public function findByCode(string $code): ?TaxClassData
    {
        return $this->map(TaxClass::query()->where('is_active', true)->where('code', $code)->first());
    }

    public function default(): ?TaxClassData
    {
        return $this->map(TaxClass::query()->where('is_active', true)->where('is_default', true)->first());
    }

    public function options(): array
    {
        return TaxClass::query()
            ->where('is_active', true)
            ->orderBy('code')
            ->get()
            ->mapWithKeys(fn (TaxClass $class): array => [$class->id => (string) $class->getTranslation('name', app()->getLocale())])
            ->all();
    }

    private function map(?TaxClass $class): ?TaxClassData
    {
        if ($class === null) {
            return null;
        }

        return new TaxClassData(
            id: $class->id,
            code: $class->code,
            name: (string) $class->getTranslation('name', app()->getLocale()),
            kind: $class->kind->value,
            isDefault: $class->is_default,
        );
    }
}
