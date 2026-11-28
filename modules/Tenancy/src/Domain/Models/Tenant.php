<?php

declare(strict_types=1);

namespace Modules\Tenancy\Domain\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Modules\Core\Domain\Concerns\HasPublicId;
use Modules\Core\Domain\Exceptions\DomainRuleViolation;
use Modules\Tenancy\Database\Factories\TenantFactory;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * A tenant / subdomain holder. Administered by the main administrator only.
 *
 * @property string $subdomain DNS-safe single label, stored lowercase
 * @property string|null $domain optional custom domain (hostname, no scheme/path), stored lowercase
 */
#[Fillable(['name', 'subdomain', 'domain', 'contact_email', 'is_active', 'notes'])]
final class Tenant extends Model
{
    /** @use HasFactory<TenantFactory> */
    use HasFactory, HasPublicId, LogsActivity, SoftDeletes;

    protected $table = 'ten_tenants';

    /**
     * Subdomain labels that can never be assigned to a tenant (platform infrastructure,
     * admin surfaces, mail and reserved/brand names).
     *
     * @var list<string>
     */
    public const RESERVED_SUBDOMAINS = [
        'admin', 'api', 'app', 'assets', 'auth', 'billing', 'blog', 'cdn', 'dashboard',
        'dealer', 'dev', 'docs', 'email', 'ftp', 'help', 'internal', 'lec', 'localhost',
        'login', 'm', 'mail', 'mobile', 'ns1', 'ns2', 'portal', 'public', 'root', 'secure',
        'shop', 'smtp', 'staging', 'static', 'status', 'store', 'support', 'system', 'test',
        'webmail', 'www',
    ];

    protected static function booted(): void
    {
        // Enforce the subdomain invariant for every caller (Filament, factories, API, jobs),
        // not just the admin form.
        self::saving(function (self $tenant): void {
            $subdomain = self::normalizeSubdomain((string) $tenant->getAttribute('subdomain'));

            if (preg_match(self::SUBDOMAIN_PATTERN, $subdomain) !== 1) {
                throw new DomainRuleViolation(__('tenancy::validation.subdomain_format'), 'tenant_invalid_subdomain');
            }

            if (in_array($subdomain, self::RESERVED_SUBDOMAINS, true)) {
                throw new DomainRuleViolation(__('tenancy::validation.subdomain_reserved'), 'tenant_reserved_subdomain');
            }
        });
    }

    /** RFC 1123 DNS label: lowercase letters, digits, hyphens; no leading/trailing hyphen; max 63. */
    public const SUBDOMAIN_PATTERN = '/^[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?$/';

    protected $attributes = ['is_active' => true];

    protected static function newFactory(): TenantFactory
    {
        return TenantFactory::new();
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    /**
     * @return HasMany<Distributor, $this>
     */
    public function distributors(): HasMany
    {
        return $this->hasMany(Distributor::class, 'tenant_id');
    }

    /**
     * Stored lowercase and trimmed.
     *
     * @return Attribute<string, string>
     */
    protected function subdomain(): Attribute
    {
        return Attribute::set(fn (string $value): string => self::normalizeSubdomain($value));
    }

    /**
     * Custom domain stored lowercase and trimmed; scheme and path are stripped.
     *
     * @return Attribute<?string, ?string>
     */
    protected function domain(): Attribute
    {
        return Attribute::set(fn (?string $value): ?string => $value === null || trim($value) === '' ? null : self::normalizeDomain($value));
    }

    /**
     * @return Attribute<?string, ?string>
     */
    protected function contactEmail(): Attribute
    {
        return Attribute::set(fn (?string $value): ?string => $value === null || trim($value) === '' ? null : mb_strtolower(trim($value)));
    }

    public static function normalizeSubdomain(string $value): string
    {
        return mb_strtolower(trim($value));
    }

    public static function normalizeDomain(string $value): string
    {
        $value = mb_strtolower(trim($value));
        $value = preg_replace('#^[a-z][a-z0-9+.-]*://#', '', $value) ?? $value;
        $value = explode('/', $value, 2)[0];
        $value = rtrim($value, '.');

        return trim($value);
    }

    public function isSubdomainReserved(?string $subdomain = null): bool
    {
        return in_array(self::normalizeSubdomain($subdomain ?? (string) $this->subdomain), self::RESERVED_SUBDOMAINS, true);
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['name', 'subdomain', 'domain', 'contact_email', 'is_active'])
            ->logOnlyDirty()
            ->dontLogEmptyChanges();
    }
}
