<?php

namespace App\Filament\Resources;

use App\Filament\Resources\ItemResource\Pages;
use App\Models\Item;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;

class ItemResource extends Resource
{
    protected static ?string $model = Item::class;

    protected static ?string $navigationIcon = 'heroicon-o-cube';

    protected static ?string $navigationGroup = 'Inventory';

    public static function form(Form $form): Form
    {
        return $form->schema([
            Forms\Components\TextInput::make('sku')->required()->maxLength(64),
            Forms\Components\TextInput::make('name')->required()->maxLength(255),
            Forms\Components\Select::make('category_id')->relationship('category', 'name')->searchable()->preload(),
            Forms\Components\Select::make('cost_code_id')->relationship('costCode', 'name')->searchable()->preload(),
            Forms\Components\TextInput::make('base_unit')->default('pcs')->required(),
            Forms\Components\TextInput::make('standard_rate')->numeric()->default(0),
            Forms\Components\TextInput::make('min_stock_level')->numeric()->default(0),
            Forms\Components\TextInput::make('barcode')->maxLength(128),
            Forms\Components\Toggle::make('is_active')->default(true),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('sku')->searchable(),
                Tables\Columns\TextColumn::make('name')->searchable(),
                Tables\Columns\TextColumn::make('base_unit'),
                Tables\Columns\TextColumn::make('standard_rate')->money('ETB'),
                Tables\Columns\TextColumn::make('min_stock_level'),
                Tables\Columns\IconColumn::make('is_active')->boolean(),
            ])
            ->actions([Tables\Actions\EditAction::make()]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListItems::route('/'),
            'create' => Pages\CreateItem::route('/create'),
            'edit' => Pages\EditItem::route('/{record}/edit'),
        ];
    }
}
