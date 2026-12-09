<?php

namespace App\Filament\Resources\DummyExpenseResource\Pages;

use App\Filament\Resources\DummyExpenseResource;
use Filament\Actions;
use Filament\Resources\Pages\ListRecords;

class ListDummyExpenses extends ListRecords
{
    protected static string $resource = DummyExpenseResource::class;

    protected function getHeaderActions(): array
    {
        return [Actions\CreateAction::make()];
    }
}
