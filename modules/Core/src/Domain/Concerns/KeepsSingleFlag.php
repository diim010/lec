<?php

declare(strict_types=1);

namespace Modules\Core\Domain\Concerns;

use Illuminate\Database\Eloquent\Model;

/**
 * Exactly-one flag (default locale, base currency, default channel): setting the flag on a
 * record clears it on all others before saving (works with a partial unique index).
 * Declare `protected static string $singleFlag = 'is_default';` on the model.
 *
 * @mixin Model
 */
trait KeepsSingleFlag
{
    public static function bootKeepsSingleFlag(): void
    {
        static::saving(function (Model $model): void {
            $flag = static::$singleFlag;

            if ($model->getAttribute($flag) && $model->isDirty($flag)) {
                $model->newQueryWithoutScopes()
                    ->when($model->exists, fn ($q) => $q->whereKeyNot($model->getKey()))
                    ->where($flag, true)
                    ->update([$flag => false]);
            }
        });
    }
}
