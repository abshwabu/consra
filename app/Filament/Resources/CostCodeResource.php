<?php

namespace App\Filament\Resources;

use App\Filament\Resources\CostCodeResource\Pages;
use App\Models\CostCode;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;

class CostCodeResource extends Resource
{
    protected static ?string $model = CostCode::class;

    protected static ?string $navigationIcon = 'heroicon-o-tag';

    protected static ?string $navigationGroup = 'Budgets & Cost Control';

    public static function form(Form $form): Form
    {
        return $form->schema([
            Forms\Components\TextInput::make('code')->required()->maxLength(32),
            Forms\Components\TextInput::make('name')->required()->maxLength(255),
            Forms\Components\Select::make('category')->options([
                'labor' => 'Labor',
                'materials' => 'Materials',
                'equipment' => 'Equipment',
                'subcontract' => 'Subcontract',
                'overhead' => 'Overhead',
                'contingency' => 'Contingency',
                'other' => 'Other',
            ])->required(),
            Forms\Components\Select::make('parent_id')->relationship('parent', 'name')->searchable()->preload(),
            Forms\Components\Toggle::make('is_active')->default(true),
            Forms\Components\Textarea::make('description')->columnSpanFull(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('code')->searchable()->sortable(),
                Tables\Columns\TextColumn::make('name')->searchable(),
                Tables\Columns\TextColumn::make('category')->badge(),
                Tables\Columns\IconColumn::make('is_active')->boolean(),
            ])
            ->actions([Tables\Actions\EditAction::make()]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListCostCodes::route('/'),
            'create' => Pages\CreateCostCode::route('/create'),
            'edit' => Pages\EditCostCode::route('/{record}/edit'),
        ];
    }
}
