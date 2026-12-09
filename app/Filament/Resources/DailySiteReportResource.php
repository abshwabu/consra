<?php

namespace App\Filament\Resources;

use App\Filament\Resources\DailySiteReportResource\Pages;
use App\Models\DailySiteReport;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;

class DailySiteReportResource extends Resource
{
    protected static ?string $model = DailySiteReport::class;

    protected static ?string $navigationIcon = 'heroicon-o-clipboard-document-check';

    protected static ?string $navigationGroup = 'Site Operations';

    public static function form(Form $form): Form
    {
        return $form->schema([
            Forms\Components\Select::make('project_id')->relationship('project', 'name')->required(),
            Forms\Components\DatePicker::make('report_date')->default(now())->required(),
            Forms\Components\Select::make('weather')->options([
                'sunny' => 'Sunny',
                'cloudy' => 'Cloudy',
                'rainy' => 'Rainy',
                'windy' => 'Windy',
            ])->default('sunny')->required(),
            Forms\Components\TextInput::make('workforce_count')->numeric()->default(0)->required(),
            Forms\Components\Textarea::make('work_done')->required()->columnSpanFull(),
            Forms\Components\Textarea::make('issues')->columnSpanFull(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('report_date', 'desc')
            ->columns([
                Tables\Columns\TextColumn::make('project.code')->label('Project'),
                Tables\Columns\TextColumn::make('report_date')->date()->sortable(),
                Tables\Columns\TextColumn::make('weather')->badge(),
                Tables\Columns\TextColumn::make('workforce_count')->label('Workers'),
                Tables\Columns\TextColumn::make('status')->badge(),
            ])
            ->actions([Tables\Actions\EditAction::make()]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListDailySiteReports::route('/'),
            'create' => Pages\CreateDailySiteReport::route('/create'),
            'edit' => Pages\EditDailySiteReport::route('/{record}/edit'),
        ];
    }
}
