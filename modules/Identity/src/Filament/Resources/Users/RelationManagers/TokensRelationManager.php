<?php

declare(strict_types=1);

namespace Modules\Identity\Filament\Resources\Users\RelationManagers;

use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Laravel\Sanctum\PersonalAccessToken;
use Modules\Core\Authorization\PermissionRegistry;
use Modules\Identity\Domain\Models\User;
use Modules\Identity\Domain\Services\Authority;
use Modules\Identity\Support\PermissionLabel;

/**
 * API tokens (Sanctum). Abilities are a subset of the platform permissions; a token
 * can never exceed its owner's permissions (enforced in ResourcePolicy).
 */
final class TokensRelationManager extends RelationManager
{
    protected static string $relationship = 'tokens';

    protected static string|\BackedEnum|null $icon = Heroicon::OutlinedKey;

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return __('identity::tokens.plural');
    }

    public function isReadOnly(): bool
    {
        return false;
    }

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('name')
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('name')->label(__('identity::tokens.fields.name'))->searchable(),
                TextColumn::make('abilities')
                    ->label(__('identity::tokens.fields.abilities'))
                    ->badge()
                    ->limitList(3)
                    ->expandableLimitedList(),
                TextColumn::make('last_used_at')->label(__('identity::tokens.fields.last_used_at'))->since()->placeholder(__('identity::users.placeholders.never')),
                TextColumn::make('expires_at')->label(__('identity::tokens.fields.expires_at'))->date()->placeholder('∞')
                    ->color(fn (PersonalAccessToken $record): ?string => $record->expires_at?->isPast() ? 'danger' : null),
            ])
            ->headerActions([
                Action::make('issue')
                    ->label(__('identity::tokens.actions.issue'))
                    ->icon(Heroicon::OutlinedPlus)
                    ->authorize(fn (): bool => $this->canIssue())
                    ->modalWidth('3xl')
                    ->schema([
                        TextInput::make('name')->label(__('identity::tokens.fields.name'))->required()->maxLength(100),
                        DatePicker::make('expires_at')
                            ->label(__('identity::tokens.fields.expires_at'))
                            ->required()
                            ->minDate(now()->addDay())
                            ->maxDate(now()->addDays((int) config('sanctum.max_token_ttl_days', 365)))
                            ->default(now()->addDays((int) config('sanctum.token_ttl_days', 90))),
                        CheckboxList::make('abilities')
                            ->label(__('identity::tokens.fields.abilities'))
                            ->options(fn (): array => $this->abilityOptions())
                            ->columns(2)
                            ->searchable()
                            ->bulkToggleable()
                            ->required(),
                    ])
                    ->action(function (array $data): void {
                        /** @var User $owner */
                        $owner = $this->getOwnerRecord();
                        abort_unless($this->canIssue(), 403);
                        /** @var User $actor */
                        $actor = auth()->user();
                        $abilities = array_values(array_intersect($data['abilities'], app(Authority::class)->issuableAbilities($actor, $owner)));

                        $token = $owner->createToken($data['name'], $abilities, Carbon::parse($data['expires_at'])->endOfDay());

                        activity('identity')->performedOn($owner)->causedBy($actor)->event('token_issued')
                            ->withProperties(['attributes' => ['name' => $data['name'], 'abilities' => $abilities]])
                            ->log('API token issued');

                        Notification::make()
                            ->title(__('identity::tokens.notifications.issued'))
                            ->body(__('identity::tokens.notifications.copy_now', ['token' => $token->plainTextToken]))
                            ->success()
                            ->persistent()
                            ->send();
                    }),
            ])
            ->recordActions([
                DeleteAction::make()
                    ->label(__('identity::tokens.actions.revoke'))
                    ->modalHeading(__('identity::tokens.actions.revoke'))
                    ->authorize(fn (PersonalAccessToken $record): bool => $this->canRevoke($record)),
            ]);
    }

    /**
     * Tokens can be issued only for yourself (or by a super-admin), and only with
     * abilities both the owner holds and the issuer may grant.
     */
    private function canIssue(): bool
    {
        $actor = auth()->user();
        $owner = $this->getOwnerRecord();

        return $actor instanceof User && $owner instanceof User
            && $actor->can('create', PersonalAccessToken::class)
            && app(Authority::class)->canIssueTokenFor($actor, $owner);
    }

    private function canRevoke(PersonalAccessToken $token): bool
    {
        $actor = auth()->user();
        $owner = $this->getOwnerRecord();

        return $actor instanceof User && $owner instanceof User
            && $actor->can('delete', $token)
            && app(Authority::class)->canRevokeTokenOf($actor, $owner);
    }

    /**
     * @return array<string, string>
     */
    private function abilityOptions(): array
    {
        /** @var User $owner */
        $owner = $this->getOwnerRecord();
        $actor = auth()->user();
        $issuable = $actor instanceof User ? app(Authority::class)->issuableAbilities($actor, $owner) : [];

        $options = [];
        foreach (app(PermissionRegistry::class)->grouped() as $module => $permissions) {
            foreach (array_intersect($permissions, $issuable) as $permission) {
                $options[$permission] = $module.' · '.PermissionLabel::for($permission);
            }
        }

        return $options;
    }
}
