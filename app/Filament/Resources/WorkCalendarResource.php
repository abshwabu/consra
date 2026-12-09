<?php

namespace App\Filament\Resources;

use App\Filament\Resources\WorkCalendarResource\Pages;
use App\Models\WorkCalendar;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;

class WorkCalendarResource extends Resource
{
    protected static ?string $model = WorkCalendar::class;

    protected static ?string $navigationIcon = 'heroicon-o-calendar-days';

    protected static ?string $navigationGroup = 'Projects';

    public static function form(Form $form): Form
    {
        return $form->schema([
            Forms\Components\TextInput::make('name')->required(),
            Forms\Components\CheckboxList::make('working_days')
                ->options([
                    1 => 'Monday',
                    2 => 'Tuesday',
                    3 => 'Wednesday',
                    4 => 'Thursday',
                    5 => 'Friday',
                    6 => 'Saturday',
                    7 => 'Sunday',
                ])
                ->default([1, 2, 3, 4, 5, 6])
                ->columns(4)
                ->required(),
            Forms\Components\TextInput::make('hours_per_day')->numeric()->default(8)->required(),
            Forms\Components\Toggle::make('is_default'),
            Forms\Components\Repeater::make('holidays')
                ->relationship()
                ->schema([
                    Forms\Components\DatePicker::make('date')->required(),
                    Forms\Components\TextInput::make('name')->required(),
                    Forms\Components\Toggle::make('is_recurring'),
                ])
                ->columns(3)
                ->columnSpanFull(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('name')->searchable(),
                Tables\Columns\TextColumn::make('hours_per_day')->suffix(' hrs'),
                Tables\Columns\TextColumn::make('holidays_count')->counts('holidays')->label('Holidays'),
                Tables\Columns\IconColumn::make('is_default')->boolean(),
            ])
            ->actions([
                Tables\Actions\EditAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListWorkCalendars::route('/'),
            'create' => Pages\CreateWorkCalendar::route('/create'),
            'edit' => Pages\EditWorkCalendar::route('/{record}/edit'),
        ];
    }
}
