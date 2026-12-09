<?php

namespace App\Filament\Resources;

use App\Filament\Resources\SubcontractResource\Pages;
use App\Models\Subcontract;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;

class SubcontractResource extends Resource
{
    protected static ?string $model = Subcontract::class;

    protected static ?string $navigationIcon = 'heroicon-o-document-duplicate';

    protected static ?string $navigationGroup = 'Procurement';

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('contract_number')->searchable(),
                Tables\Columns\TextColumn::make('project.code')->label('Project'),
                Tables\Columns\TextColumn::make('subcontractor.name')->label('Subcontractor'),
                Tables\Columns\TextColumn::make('contract_value')->money('ETB'),
                Tables\Columns\TextColumn::make('retention_percent')->suffix('%'),
                Tables\Columns\TextColumn::make('status')->badge(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListSubcontracts::route('/'),
        ];
    }
}
