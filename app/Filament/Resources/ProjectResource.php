<?php

namespace App\Filament\Resources;

use App\Filament\Resources\ProjectResource\Pages;
use App\Models\Project;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;

class ProjectResource extends Resource
{
    protected static ?string $model = Project::class;

    protected static ?string $navigationIcon = 'heroicon-o-briefcase';

    protected static ?string $navigationGroup = 'Projects';

    public static function form(Form $form): Form
    {
        return $form->schema([
            Forms\Components\TextInput::make('code')->required()->maxLength(32),
            Forms\Components\TextInput::make('name')->required()->maxLength(255),
            Forms\Components\Select::make('client_id')->relationship('client', 'name')->searchable()->preload(),
            Forms\Components\Select::make('project_manager_id')->relationship('projectManager', 'name')->searchable()->preload(),
            Forms\Components\Select::make('work_calendar_id')->relationship('workCalendar', 'name')->preload(),
            Forms\Components\Select::make('type')->options([
                'building' => 'Building',
                'road' => 'Road',
                'bridge' => 'Bridge',
                'water' => 'Water',
                'industrial' => 'Industrial',
                'renovation' => 'Renovation',
                'other' => 'Other',
            ])->default('building')->required(),
            Forms\Components\Select::make('status')->options([
                'planning' => 'Planning',
                'active' => 'Active',
                'on_hold' => 'On Hold',
                'completed' => 'Completed',
                'cancelled' => 'Cancelled',
            ])->default('planning')->required(),
            Forms\Components\TextInput::make('contract_value')->numeric()->default(0),
            Forms\Components\TextInput::make('currency')->default('ETB')->length(3),
            Forms\Components\TextInput::make('site_location')->maxLength(255),
            Forms\Components\TextInput::make('latitude')->numeric(),
            Forms\Components\TextInput::make('longitude')->numeric(),
            Forms\Components\DatePicker::make('planned_start_date'),
            Forms\Components\DatePicker::make('planned_end_date'),
            Forms\Components\Textarea::make('description')->columnSpanFull(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('code')->searchable()->sortable(),
                Tables\Columns\TextColumn::make('name')->searchable()->sortable(),
                Tables\Columns\TextColumn::make('client.name')->label('Client'),
                Tables\Columns\TextColumn::make('type')->badge(),
                Tables\Columns\TextColumn::make('status')->badge(),
                Tables\Columns\TextColumn::make('contract_value')->money(fn ($record) => $record->currency),
                Tables\Columns\TextColumn::make('progress_percent')->suffix('%')->sortable(),
            ])
            ->actions([
                Tables\Actions\EditAction::make(),
                Tables\Actions\Action::make('gantt')
                    ->label('Gantt')
                    ->icon('heroicon-o-chart-bar')
                    ->url(fn (Project $record) => route('projects.gantt', $record))
                    ->openUrlInNewTab(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListProjects::route('/'),
            'create' => Pages\CreateProject::route('/create'),
            'edit' => Pages\EditProject::route('/{record}/edit'),
        ];
    }
}
