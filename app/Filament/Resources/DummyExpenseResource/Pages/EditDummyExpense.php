<?php

namespace App\Filament\Resources\DummyExpenseResource\Pages;

use App\Filament\Resources\DummyExpenseResource;
use Filament\Resources\Pages\EditRecord;

class EditDummyExpense extends EditRecord
{
    protected static string $resource = DummyExpenseResource::class;
}
