<?php

declare(strict_types=1);

namespace Modules\Localization\Domain\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Modules\Core\Domain\Concerns\HasPublicId;
use Modules\Core\Domain\Concerns\KeepsSingleFlag;
use Modules\Core\Domain\Exceptions\DomainRuleViolation;

#[Fillable(['code', 'name', 'native_name', 'fallback_code', 'is_rtl', 'is_active', 'is_default', 'sort'])]
final class Locale extends Model
{
    use HasPublicId, KeepsSingleFlag;

    protected static string $singleFlag = 'is_default';

    protected $table = 'loc_locales';

    protected $attributes = ['is_rtl' => false, 'is_active' => true, 'is_default' => false, 'sort' => 0];

    protected static function booted(): void
    {
        self::deleting(function (self $locale): void {
            if (! $locale->isDeletable()) {
                throw new DomainRuleViolation(__('localization::locales.errors.in_use', ['code' => $locale->code]), 'locale_in_use', 409);
            }
        });
    }

    public function isDeletable(): bool
    {
        return ! $this->is_default
            && ! DB::table('loc_channels')->whereNull('deleted_at')->where(fn ($q) => $q->where('default_locale', $this->code)->orWhereJsonContains('locales', $this->code))->exists()
            && ! DB::table('loc_locales')->where('fallback_code', $this->code)->exists();
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['is_rtl' => 'boolean', 'is_active' => 'boolean', 'is_default' => 'boolean', 'sort' => 'integer'];
    }
}
