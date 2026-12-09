<?php

namespace App\Filament\Resources;

use App\Filament\Resources\ChangeOrderResource\Pages;
use App\Models\ChangeOrder;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;

class ChangeOrderResource extends Resource
{
    protected static ?string $model = ChangeOrder::class;

    protected static ?string $navigationIcon = 'heroicon-o-document-plus';

    protected static ?string $navigationGroup = 'Site Operations';

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('co_number')->searchable(),
                Tables\Columns\TextColumn::make('project.code')->label('Project'),
                Tables\Columns\TextColumn::make('title')->searchable(),
                Tables\Columns\TextColumn::make('cost_impact')->money('ETB'),
                Tables\Columns\TextColumn::make('schedule_impact_days')->suffix(' days'),
                Tables\Columns\TextColumn::make('approval_status')->badge(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListChangeOrders::route('/'),
        ];
    }
}
