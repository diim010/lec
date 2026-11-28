<?php

declare(strict_types=1);

namespace Modules\Identity\Domain\Models;

use Filament\Models\Contracts\FilamentUser;
use Filament\Models\Contracts\HasName;
use Filament\Panel;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;
use Modules\Core\Authorization\Roles;
use Modules\Core\Domain\Concerns\HasPublicId;
use Modules\Identity\Database\Factories\UserFactory;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;
use Spatie\Permission\Traits\HasRoles;

#[Fillable(['name', 'email', 'password', 'is_active', 'locale', 'timezone'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable implements FilamentUser, HasName
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, HasPublicId, HasRoles, LogsActivity, Notifiable, SoftDeletes;

    /** @var array<string, mixed> */
    protected $attributes = [
        'is_active' => true,
    ];

    protected static function booted(): void
    {
        // Deactivation or deletion revokes all API tokens.
        static::updated(function (self $user): void {
            if ($user->wasChanged('is_active') && ! $user->is_active) {
                $user->tokens()->delete();
            }
        });
        static::deleted(fn (self $user) => $user->tokens()->delete());
    }

    protected static function newFactory(): UserFactory
    {
        return UserFactory::new();
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'last_login_at' => 'datetime',
            'is_active' => 'boolean',
            'password' => 'hashed',
        ];
    }

    /**
     * Unlike trashed(), this is safe on freshly created models where Laravel has not
     * materialised the null `deleted_at` attribute in memory yet.
     */
    public function isSoftDeleted(): bool
    {
        return $this->getRawOriginal('deleted_at') !== null;
    }

    public function canAccessPanel(Panel $panel): bool
    {
        if (! $this->is_active || $this->isSoftDeleted()) {
            return false;
        }

        /** @var array<string, array{role: string, path: string}> $partnerPanels */
        $partnerPanels = config('identity.impersonation.panels', []);

        if (array_key_exists($panel->getId(), $partnerPanels)) {
            // Super-admins enter partner panels only through an audited impersonation
            // session, never with their own role.
            return ! $this->hasRole(Roles::SUPER_ADMIN)
                && $this->hasRole($partnerPanels[$panel->getId()]['role']);
        }

        // Unknown or removed panels never grant access by default.
        return $panel->getId() === 'admin' && $this->roles()->exists();
    }

    public function getFilamentName(): string
    {
        return $this->name;
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['name', 'email', 'is_active'])
            ->logOnlyDirty()
            ->dontLogEmptyChanges();
    }
}
