<?php

namespace App\Filament\Resources;

use App\Filament\Resources\ApprovalWorkflowResource\Pages;
use App\Models\ApprovalWorkflow;
use App\Models\DummyExpense;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;

class ApprovalWorkflowResource extends Resource
{
    protected static ?string $model = ApprovalWorkflow::class;

    protected static ?string $navigationIcon = 'heroicon-o-arrow-path-rounded-square';

    protected static ?string $navigationGroup = 'Approvals';

    public static function form(Form $form): Form
    {
        return $form->schema([
            Forms\Components\TextInput::make('name')->required(),
            Forms\Components\TextInput::make('code')->required(),
            Forms\Components\Select::make('approvable_type')
                ->options([
                    DummyExpense::class => 'Dummy Expense',
                ])
                ->required(),
            Forms\Components\Toggle::make('is_active')->default(true),
            Forms\Components\Textarea::make('description')->columnSpanFull(),
            Forms\Components\Repeater::make('steps')
                ->relationship()
                ->schema([
                    Forms\Components\TextInput::make('step_order')->numeric()->required(),
                    Forms\Components\TextInput::make('name')->required(),
                    Forms\Components\TextInput::make('role_name')->required(),
                    Forms\Components\TextInput::make('min_amount')->numeric()->nullable(),
                    Forms\Components\TextInput::make('max_amount')->numeric()->nullable(),
                    Forms\Components\Toggle::make('is_required')->default(true),
                    Forms\Components\Toggle::make('allow_self_approval')->default(false),
                ])
                ->columns(3)
                ->columnSpanFull(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('code')->searchable(),
                Tables\Columns\TextColumn::make('name')->searchable(),
                Tables\Columns\TextColumn::make('approvable_type')->formatStateUsing(fn ($state) => class_basename($state)),
                Tables\Columns\TextColumn::make('steps_count')->counts('steps')->label('Steps'),
                Tables\Columns\IconColumn::make('is_active')->boolean(),
            ])
            ->actions([
                Tables\Actions\EditAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListApprovalWorkflows::route('/'),
            'create' => Pages\CreateApprovalWorkflow::route('/create'),
            'edit' => Pages\EditApprovalWorkflow::route('/{record}/edit'),
        ];
    }
}
