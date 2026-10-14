<?php

declare(strict_types=1);

namespace Modules\Localization\Domain\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Modules\Core\Domain\Concerns\HasPublicId;
use Modules\Core\Domain\Concerns\KeepsSingleFlag;
use Modules\Core\Domain\Exceptions\DomainRuleViolation;
use Modules\Localization\Domain\Enums\ChannelType;
use Modules\Localization\Domain\Enums\TaxAddressBasis;
use Modules\Localization\Domain\Enums\TaxMode;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;
use Spatie\Translatable\HasTranslations;

#[Fillable(['code', 'name', 'type', 'hostname', 'default_locale', 'locales', 'default_currency', 'currencies', 'tax_mode', 'tax_address_basis', 'country_codes', 'origin_address', 'is_active', 'is_default', 'settings'])]
final class Channel extends Model
{
    use HasPublicId, HasTranslations, KeepsSingleFlag, LogsActivity, SoftDeletes;

    protected static string $singleFlag = 'is_default';

    protected $table = 'loc_channels';

    /** @var list<string> */
    public array $translatable = ['name'];

    protected $attributes = [
        'type' => 'storefront', 'tax_mode' => 'inclusive', 'tax_address_basis' => 'shipping',
        'country_codes' => '[]', 'settings' => '{}', 'is_active' => true, 'is_default' => false,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => ChannelType::class,
            'tax_mode' => TaxMode::class,
            'tax_address_basis' => TaxAddressBasis::class,
            'locales' => 'array',
            'currencies' => 'array',
            'country_codes' => 'array',
            'origin_address' => 'array',
            'settings' => 'array',
            'is_active' => 'boolean',
            'is_default' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        self::deleting(function (self $channel): void {
            if (! $channel->isDeletable()) {
                throw new DomainRuleViolation(__('localization::channels.errors.undeletable'), 'channel_undeletable', 409);
            }
        });

        self::updating(function (self $channel): void {
            // The storefront resolves its context through an active channel: keep at least one.
            if ($channel->isDirty('is_active') && ! $channel->is_active && ! $channel->isDeletable()) {
                throw new DomainRuleViolation(__('localization::channels.errors.undeletable'), 'channel_undeletable', 409);
            }
        });
    }

    /**
     * Neither the default channel nor the last active one can be removed or deactivated.
     */
    public function isDeletable(): bool
    {
        return ! $this->is_default
            && self::query()->where('is_active', true)->whereKeyNot($this->getKey())->exists();
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logFillable()->logOnlyDirty()->dontLogEmptyChanges();
    }
}
