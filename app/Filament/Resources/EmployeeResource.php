<?php

namespace App\Filament\Resources;

use App\Filament\Resources\EmployeeResource\Pages;
use App\Models\Employee;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;

class EmployeeResource extends Resource
{
    protected static ?string $model = Employee::class;

    protected static ?string $navigationIcon = 'heroicon-o-identification';

    protected static ?string $navigationGroup = 'HR & Payroll';

    public static function form(Form $form): Form
    {
        return $form->schema([
            Forms\Components\TextInput::make('employee_number')->required()->maxLength(32),
            Forms\Components\TextInput::make('full_name')->required()->maxLength(255),
            Forms\Components\Select::make('employment_type')->options([
                'permanent' => 'Permanent',
                'contract' => 'Contract',
                'daily_labor' => 'Daily Labor',
            ])->default('permanent')->required(),
            Forms\Components\TextInput::make('job_title')->maxLength(120),
            Forms\Components\Select::make('crew_id')->relationship('crew', 'name')->preload(),
            Forms\Components\TextInput::make('basic_salary')->numeric()->default(0),
            Forms\Components\TextInput::make('daily_rate')->numeric()->default(0),
            Forms\Components\TextInput::make('hourly_rate')->numeric()->default(0),
            Forms\Components\Select::make('status')->options([
                'active' => 'Active',
                'on_leave' => 'On Leave',
                'terminated' => 'Terminated',
            ])->default('active')->required(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('employee_number')->searchable(),
                Tables\Columns\TextColumn::make('full_name')->searchable(),
                Tables\Columns\TextColumn::make('employment_type')->badge(),
                Tables\Columns\TextColumn::make('job_title'),
                Tables\Columns\TextColumn::make('basic_salary')->money('ETB'),
                Tables\Columns\TextColumn::make('status')->badge(),
            ])
            ->actions([Tables\Actions\EditAction::make()]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListEmployees::route('/'),
            'create' => Pages\CreateEmployee::route('/create'),
            'edit' => Pages\EditEmployee::route('/{record}/edit'),
        ];
    }
}
