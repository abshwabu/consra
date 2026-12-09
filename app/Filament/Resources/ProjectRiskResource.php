<?php

namespace App\Filament\Resources;

use App\Filament\Resources\ProjectRiskResource\Pages;
use App\Models\ProjectRisk;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;

class ProjectRiskResource extends Resource
{
    protected static ?string $model = ProjectRisk::class;

    protected static ?string $navigationIcon = 'heroicon-o-exclamation-triangle';

    protected static ?string $navigationGroup = 'Dashboards & Reporting';

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('risk_code')->searchable(),
                Tables\Columns\TextColumn::make('project.code')->label('Project'),
                Tables\Columns\TextColumn::make('title')->searchable(),
                Tables\Columns\TextColumn::make('category')->badge(),
                Tables\Columns\TextColumn::make('probability'),
                Tables\Columns\TextColumn::make('impact'),
                Tables\Columns\TextColumn::make('risk_score')->sortable(),
                Tables\Columns\TextColumn::make('severity')->badge(),
                Tables\Columns\TextColumn::make('status')->badge(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListProjectRisks::route('/'),
        ];
    }
}
