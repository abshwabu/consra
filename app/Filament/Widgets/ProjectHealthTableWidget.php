<?php

namespace App\Filament\Widgets;

use App\Models\Project;
use Filament\Tables;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget as BaseWidget;

class ProjectHealthTableWidget extends BaseWidget
{
    protected static ?int $sort = 2;

    protected int|string|array $columnSpan = 'full';

    protected static ?string $heading = 'Projects Overview';

    public function table(Table $table): Table
    {
        return $table
            ->query(Project::query()->with('client', 'projectManager')->latest())
            ->columns([
                Tables\Columns\TextColumn::make('code')->label('Code')->searchable(),
                Tables\Columns\TextColumn::make('name')->label('Project')->searchable(),
                Tables\Columns\TextColumn::make('client.name')->label('Client'),
                Tables\Columns\TextColumn::make('projectManager.name')->label('PM'),
                Tables\Columns\TextColumn::make('contract_value')->money('ETB'),
                Tables\Columns\TextColumn::make('progress_percent')->label('Progress')->suffix('%'),
                Tables\Columns\TextColumn::make('status')->badge(),
            ]);
    }
}
