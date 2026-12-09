<?php

namespace App\Filament\Resources;

use App\Filament\Resources\DummyExpenseResource\Pages;
use App\Models\DummyExpense;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Support\Facades\Auth;

class DummyExpenseResource extends Resource
{
    protected static ?string $model = DummyExpense::class;

    protected static ?string $navigationIcon = 'heroicon-o-document-currency-dollar';

    protected static ?string $navigationGroup = 'Approvals';

    public static function form(Form $form): Form
    {
        return $form->schema([
            Forms\Components\TextInput::make('reference_number')->required(),
            Forms\Components\TextInput::make('title')->required(),
            Forms\Components\TextInput::make('amount')->numeric()->required(),
            Forms\Components\TextInput::make('currency')->default('ETB')->length(3)->required(),
            Forms\Components\DatePicker::make('expense_date')->default(now())->required(),
            Forms\Components\Textarea::make('description')->columnSpanFull(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('reference_number')->searchable(),
                Tables\Columns\TextColumn::make('title')->searchable(),
                Tables\Columns\TextColumn::make('amount')->money(fn ($record) => $record->currency),
                Tables\Columns\TextColumn::make('expense_date')->date(),
                Tables\Columns\TextColumn::make('approval_status')->badge(),
            ])
            ->actions([
                Tables\Actions\EditAction::make(),
                Tables\Actions\Action::make('submit')
                    ->label('Submit for Approval')
                    ->icon('heroicon-o-paper-airplane')
                    ->visible(fn (DummyExpense $record) => $record->approval_status === 'draft')
                    ->action(fn (DummyExpense $record) => $record->submitForApproval(Auth::user())),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListDummyExpenses::route('/'),
            'create' => Pages\CreateDummyExpense::route('/create'),
            'edit' => Pages\EditDummyExpense::route('/{record}/edit'),
        ];
    }
}
