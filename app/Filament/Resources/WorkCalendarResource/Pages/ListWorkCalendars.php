<?php

namespace App\Filament\Resources\WorkCalendarResource\Pages;

use App\Filament\Resources\WorkCalendarResource;
use Filament\Actions;
use Filament\Resources\Pages\ListRecords;

class ListWorkCalendars extends ListRecords
{
    protected static string $resource = WorkCalendarResource::class;

    protected function getHeaderActions(): array
    {
        return [Actions\CreateAction::make()];
    }
}
