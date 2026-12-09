<?php

namespace App\Filament\Resources;

use App\Filament\Resources\EquipmentResource\Pages;
use App\Models\Equipment;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;

class EquipmentResource extends Resource
{
    protected static ?string $model = Equipment::class;

    protected static ?string $navigationIcon = 'heroicon-o-truck';

    protected static ?string $navigationGroup = 'Fleet & Equipment';

    public static function form(Form $form): Form
    {
        return $form->schema([
            Forms\Components\TextInput::make('code')->required()->maxLength(32),
            Forms\Components\TextInput::make('name')->required()->maxLength(255),
            Forms\Components\Select::make('category_id')->relationship('category', 'name')->preload(),
            Forms\Components\Select::make('ownership_type')->options([
                'owned' => 'Owned',
                'rented' => 'Rented',
            ])->default('owned')->required(),
            Forms\Components\TextInput::make('plate_number')->maxLength(64),
            Forms\Components\TextInput::make('purchase_cost')->numeric()->default(0),
            Forms\Components\TextInput::make('hourly_rate')->numeric()->default(0),
            Forms\Components\TextInput::make('daily_rate')->numeric()->default(0),
            Forms\Components\Select::make('status')->options([
                'available' => 'Available',
                'allocated' => 'Allocated',
                'in_maintenance' => 'In Maintenance',
                'broken_down' => 'Broken Down',
                'retired' => 'Retired',
            ])->default('available')->required(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('code')->searchable(),
                Tables\Columns\TextColumn::make('name')->searchable(),
                Tables\Columns\TextColumn::make('ownership_type')->badge(),
                Tables\Columns\TextColumn::make('current_hours')->suffix(' hrs'),
                Tables\Columns\TextColumn::make('hourly_rate')->money('ETB'),
                Tables\Columns\TextColumn::make('status')->badge(),
            ])
            ->actions([Tables\Actions\EditAction::make()]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListEquipment::route('/'),
            'create' => Pages\CreateEquipment::route('/create'),
            'edit' => Pages\EditEquipment::route('/{record}/edit'),
        ];
    }
}
