<?php

namespace App\Filament\Widgets;

use App\Models\ProjectRisk;
use Filament\Tables;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget as BaseWidget;

class TopProjectRisksWidget extends BaseWidget
{
    protected static ?int $sort = 3;

    protected int|string|array $columnSpan = 'full';

    protected static ?string $heading = 'Top Active Project Risks';

    public function table(Table $table): Table
    {
        return $table
            ->query(ProjectRisk::query()->with('project')->whereNotIn('status', ['closed'])->orderByDesc('risk_score'))
            ->columns([
                Tables\Columns\TextColumn::make('risk_code')->label('Code'),
                Tables\Columns\TextColumn::make('project.code')->label('Project'),
                Tables\Columns\TextColumn::make('title')->label('Risk'),
                Tables\Columns\TextColumn::make('category')->badge(),
                Tables\Columns\TextColumn::make('risk_score')->label('Score'),
                Tables\Columns\TextColumn::make('severity')->badge(),
                Tables\Columns\TextColumn::make('status')->badge(),
            ]);
    }
}
