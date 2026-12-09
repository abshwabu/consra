<?php

namespace App\Filament\Resources\DummyExpenseResource\Pages;

use App\Filament\Resources\DummyExpenseResource;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Support\Facades\Auth;

class CreateDummyExpense extends CreateRecord
{
    protected static string $resource = DummyExpenseResource::class;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $data['requested_by'] = Auth::id();

        return $data;
    }
}
