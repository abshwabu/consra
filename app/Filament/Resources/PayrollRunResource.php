<?php

namespace App\Filament\Resources;

use App\Filament\Resources\PayrollRunResource\Pages;
use App\Models\PayrollRun;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;

class PayrollRunResource extends Resource
{
    protected static ?string $model = PayrollRun::class;

    protected static ?string $navigationIcon = 'heroicon-o-currency-dollar';

    protected static ?string $navigationGroup = 'HR & Payroll';

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('run_number')->searchable(),
                Tables\Columns\TextColumn::make('period_name'),
                Tables\Columns\TextColumn::make('total_gross')->money('ETB'),
                Tables\Columns\TextColumn::make('total_income_tax')->money('ETB'),
                Tables\Columns\TextColumn::make('total_net_pay')->money('ETB'),
                Tables\Columns\TextColumn::make('status')->badge(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListPayrollRuns::route('/'),
        ];
    }
}
