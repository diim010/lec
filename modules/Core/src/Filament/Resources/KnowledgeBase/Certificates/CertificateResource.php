<?php

declare(strict_types=1);

namespace Modules\Core\Filament\Resources\KnowledgeBase\Certificates;

use Filament\Schemas\Schema;
use Filament\Resources\Resource;
use Filament\Tables\Table;

final class CertificateResource extends Resource
{
    protected static ?string $model = null;

    protected static ?int $navigationSort = 1;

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