<?php

declare(strict_types=1);

namespace Modules\Core\Filament\Resources\KnowledgeBase\OtherData;

use Filament\Schemas\Schema;
use Filament\Resources\Resource;
use Filament\Tables\Table;

final class OtherDataResource extends Resource
{
    protected static ?string $model = null;

    protected static ?int $navigationSort = 3;

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            // Empty form for now
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table;
    }

    public static function getRelations(): array
    {
        return [];
    }

    public static function getPages(): array
    {
        return [];
    }
}