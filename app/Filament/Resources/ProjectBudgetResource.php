<?php

namespace App\Filament\Resources;

use App\Filament\Resources\ProjectBudgetResource\Pages;
use App\Models\ProjectBudget;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;

class ProjectBudgetResource extends Resource
{
    protected static ?string $model = ProjectBudget::class;

    protected static ?string $navigationIcon = 'heroicon-o-calculator';

    protected static ?string $navigationGroup = 'Budgets & Cost Control';

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('project.code')->label('Project')->searchable(),
                Tables\Columns\TextColumn::make('version')->prefix('v')->sortable(),
                Tables\Columns\TextColumn::make('name')->searchable(),
                Tables\Columns\TextColumn::make('status')->badge(),
                Tables\Columns\IconColumn::make('is_current')->boolean(),
                Tables\Columns\TextColumn::make('total_budget')->money('ETB'),
                Tables\Columns\TextColumn::make('approved_at')->dateTime(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListProjectBudgets::route('/'),
        ];
    }
}
