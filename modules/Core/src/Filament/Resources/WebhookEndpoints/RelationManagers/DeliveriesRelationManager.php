<?php

declare(strict_types=1);

namespace Modules\Core\Filament\Resources\WebhookEndpoints\RelationManagers;

use Filament\Actions\Action;
use Filament\Actions\ViewAction;
use Filament\Infolists\Components\CodeEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Modules\Core\Infrastructure\Webhooks\DeliverWebhook;
use Modules\Core\Infrastructure\Webhooks\WebhookDelivery;

final class DeliveriesRelationManager extends RelationManager
{
    protected static string $relationship = 'deliveries';

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return __('core::webhooks.deliveries');
    }

    public function isReadOnly(): bool
    {
        return false;
    }

    public function infolist(Schema $schema): Schema
    {
        return $schema->columns(4)->components([
            TextEntry::make('event')->badge(),
            TextEntry::make('status')->badge(),
            TextEntry::make('response_status')->placeholder('—'),
            TextEntry::make('duration_ms')->suffix(' ms')->placeholder('—'),
            CodeEntry::make('payload')->columnSpanFull(),
            TextEntry::make('response_body')->columnSpanFull()->placeholder('—'),
        ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->poll('15s')
            ->columns([
                TextColumn::make('created_at')->dateTime()->sortable(),
                TextColumn::make('event')->badge()->color('gray'),
                TextColumn::make('status')->badge()->color(fn (string $state): string => match ($state) {
                    'succeeded' => 'success', 'failed' => 'warning', 'dead' => 'danger', default => 'info',
                }),
                TextColumn::make('attempts')->alignCenter(),
                TextColumn::make('response_status')->placeholder('—')->alignCenter(),
                TextColumn::make('next_attempt_at')->since()->placeholder('—'),
            ])
            ->filters([
                SelectFilter::make('status')->options(['pending' => 'pending', 'succeeded' => 'succeeded', 'failed' => 'failed', 'dead' => 'dead']),
            ])
            ->recordActions([
                ViewAction::make()->slideOver(),
                Action::make('retry')
                    ->icon(Heroicon::OutlinedArrowPath)
                    ->visible(fn (WebhookDelivery $record): bool => in_array($record->status, ['failed', 'dead'], true))
                    ->requiresConfirmation()
                    ->action(function (WebhookDelivery $record): void {
                        $record->forceFill(['status' => 'pending', 'attempts' => 0, 'next_attempt_at' => now()])->save();
                        DeliverWebhook::dispatch($record->id);
                    }),
            ]);
    }
}
