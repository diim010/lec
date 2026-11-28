<?php

declare(strict_types=1);

namespace Modules\Tenancy\Domain\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Database\Eloquent\Model;

/**
 * Uniqueness on lower(column) against a model table, ignoring a record (by primary key)
 * and ignoring soft-deleted rows. Input is trimmed and lowercased before comparison.
 *
 * @template TModel of Model
 */
final class CaseInsensitiveUnique implements ValidationRule
{
    /**
     * @param  class-string<TModel>  $model
     * @param  array<string, mixed>  $where
     * @param  (Closure(string): string)|null  $normalizer
     */
    public function __construct(
        private readonly string $model,
        private readonly string $column,
        private readonly mixed $ignoreKey = null,
        private readonly array $where = [],
        private readonly ?Closure $normalizer = null,
    ) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) && ! is_numeric($value)) {
            return;
        }

        $raw = trim((string) $value);

        // Nothing to compare when the (optional) value is blank.
        if ($raw === '') {
            return;
        }

        $value = $this->normalizer !== null ? ($this->normalizer)($raw) : mb_strtolower($raw);

        /** @var Model $model */
        $model = new $this->model;
        $keyName = $model->getKeyName();

        $query = $model->newQuery()
            ->whereRaw('lower('.$model->getConnection()->getQueryGrammar()->wrap($this->column).') = ?', [$value]);

        foreach ($this->where as $column => $constraint) {
            $query->where($column, $constraint);
        }

        if ($this->ignoreKey !== null) {
            $query->where($keyName, '!=', $this->ignoreKey);
        }

        if ($query->exists()) {
            $fail(__('tenancy::validation.unique'));
        }
    }
}
