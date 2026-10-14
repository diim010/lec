<?php

declare(strict_types=1);

namespace Modules\Localization\Domain\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Modules\Core\Domain\Concerns\HasPublicId;
use Modules\Core\Domain\Concerns\KeepsSingleFlag;
use Modules\Core\Domain\Exceptions\DomainRuleViolation;
use Modules\Localization\Domain\Enums\RoundingMode;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;
use Spatie\Translatable\HasTranslations;

#[Fillable(['code', 'numeric_code', 'name', 'symbol', 'decimals', 'rounding_mode', 'cash_rounding_step', 'is_active', 'is_base', 'sort'])]
final class Currency extends Model
{
    use HasPublicId, HasTranslations, KeepsSingleFlag, LogsActivity;

    protected static string $singleFlag = 'is_base';

    protected $table = 'loc_currencies';

    /** @var list<string> */
    public array $translatable = ['name'];

    protected $attributes = ['decimals' => 2, 'rounding_mode' => 'half_up', 'is_active' => true, 'is_base' => false, 'sort' => 0];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'decimals' => 'integer',
            'cash_rounding_step' => 'integer',
            'rounding_mode' => RoundingMode::class,
            'is_active' => 'boolean',
            'is_base' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        self::deleting(function (self $currency): void {
            if ($currency->isInUse()) {
                throw new DomainRuleViolation(__('localization::currencies.errors.in_use', ['code' => $currency->code]), 'currency_in_use', 409);
            }
        });

        self::updating(function (self $currency): void {
            // Money is stored as integer minor units: changing the scale of a used currency would reinterpret every stored amount.
            if ($currency->isDirty('decimals') && $currency->isInUse()) {
                throw new DomainRuleViolation(__('localization::currencies.errors.decimals_locked', ['code' => $currency->code]), 'currency_decimals_locked', 409);
            }
        });
    }

    /**
     * Referenced by channels, exchange rates or countries, or the base currency.
     */
    public function isInUse(): bool
    {
        return $this->is_base
            || DB::table('loc_exchange_rates')->where('base_currency', $this->code)->orWhere('quote_currency', $this->code)->exists()
            || DB::table('loc_channels')->whereNull('deleted_at')->where(fn ($q) => $q->where('default_currency', $this->code)->orWhereJsonContains('currencies', $this->code))->exists()
            || DB::table('loc_countries')->where('currency_code', $this->code)->exists();
    }

    public function isDeletable(): bool
    {
        return ! $this->isInUse();
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logOnly(['code', 'decimals', 'rounding_mode', 'is_active', 'is_base'])->logOnlyDirty()->dontLogEmptyChanges();
    }
}
