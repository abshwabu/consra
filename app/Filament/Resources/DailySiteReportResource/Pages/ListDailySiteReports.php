<?php

namespace App\Filament\Resources\DailySiteReportResource\Pages;

use App\Filament\Resources\DailySiteReportResource;
use Filament\Actions;
use Filament\Resources\Pages\ListRecords;

class ListDailySiteReports extends ListRecords
{
    protected static string $resource = DailySiteReportResource::class;

    protected function getHeaderActions(): array
    {
        return [Actions\CreateAction::make()];
    }
}
