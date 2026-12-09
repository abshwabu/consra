<?php

namespace App\Filament\Resources;

use App\Filament\Resources\ApprovalRequestResource\Pages;
use App\Models\ApprovalRequest;
use App\Services\ApprovalService;
use Filament\Forms;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Support\Facades\Auth;

class ApprovalRequestResource extends Resource
{
    protected static ?string $model = ApprovalRequest::class;

    protected static ?string $navigationIcon = 'heroicon-o-check-badge';

    protected static ?string $navigationGroup = 'Approvals';

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('id')->sortable(),
                Tables\Columns\TextColumn::make('approvable_type')->formatStateUsing(fn ($state) => class_basename($state)),
                Tables\Columns\TextColumn::make('approvable_id'),
                Tables\Columns\TextColumn::make('requester.name')->label('Requested By'),
                Tables\Columns\TextColumn::make('amount')->money(fn ($record) => $record->currency),
                Tables\Columns\TextColumn::make('current_step_order')->label('Step'),
                Tables\Columns\TextColumn::make('status')->badge(),
                Tables\Columns\TextColumn::make('submitted_at')->dateTime(),
            ])
            ->actions([
                Tables\Actions\Action::make('approve')
                    ->color('success')
                    ->icon('heroicon-o-check')
                    ->visible(fn (ApprovalRequest $record) => app(ApprovalService::class)->userCanActOn($record, Auth::user()))
                    ->form([Forms\Components\Textarea::make('comment')])
                    ->action(fn (ApprovalRequest $record, array $data) => app(ApprovalService::class)->approve($record, Auth::user(), $data['comment'] ?? null)),
                Tables\Actions\Action::make('reject')
                    ->color('danger')
                    ->icon('heroicon-o-x-mark')
                    ->visible(fn (ApprovalRequest $record) => app(ApprovalService::class)->userCanActOn($record, Auth::user()))
                    ->form([Forms\Components\Textarea::make('comment')->required()])
                    ->action(fn (ApprovalRequest $record, array $data) => app(ApprovalService::class)->reject($record, Auth::user(), $data['comment'])),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListApprovalRequests::route('/'),
        ];
    }
}
