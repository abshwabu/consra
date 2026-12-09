<?php

namespace App\Filament\Resources;

use App\Filament\Resources\DrawingResource\Pages;
use App\Models\Drawing;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;

class DrawingResource extends Resource
{
    protected static ?string $model = Drawing::class;

    protected static ?string $navigationIcon = 'heroicon-o-map';

    protected static ?string $navigationGroup = 'Documents & Drawings';

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('drawing_number')->searchable(),
                Tables\Columns\TextColumn::make('title')->searchable(),
                Tables\Columns\TextColumn::make('project.code')->label('Project'),
                Tables\Columns\TextColumn::make('discipline')->badge(),
                Tables\Columns\TextColumn::make('current_revision_code')->label('Current Rev')->badge(),
                Tables\Columns\TextColumn::make('status')->badge(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListDrawings::route('/'),
        ];
    }
}
