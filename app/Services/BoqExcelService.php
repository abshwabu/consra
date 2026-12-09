<?php

namespace App\Services;

use App\Models\BoqItem;
use App\Models\CostCode;
use App\Models\Project;
use App\Models\WbsItem;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Reader\XLSX\Reader;
use OpenSpout\Writer\XLSX\Writer;

class BoqExcelService
{
    public function exportToXlsx(Project $project): string
    {
        $path = sys_get_temp_dir() . DIRECTORY_SEPARATOR . "boq-project-{$project->id}-" . uniqid() . '.xlsx';

        $writer = new Writer();
        $writer->openToFile($path);

        $writer->addRow(Row::fromValues([
            'Item Code',
            'Description',
            'Unit',
            'Quantity',
            'Unit Rate',
            'Markup %',
            'Base Amount',
            'Total Amount',
            'WBS Code',
            'Cost Code',
        ]));

        $items = BoqItem::query()
            ->where('project_id', $project->id)
            ->with(['wbsItem', 'costCode'])
            ->orderBy('sort_order')
            ->get();

        foreach ($items as $item) {
            $writer->addRow(Row::fromValues([
                $item->item_code,
                $item->description,
                $item->unit,
                (float) $item->quantity,
                (float) $item->unit_rate,
                (float) $item->markup_percent,
                (float) $item->base_amount,
                (float) $item->total_amount,
                $item->wbsItem?->code ?? '',
                $item->costCode?->code ?? '',
            ]));
        }

        $writer->close();

        return $path;
    }

    public function importFromXlsx(Project $project, string $filePath): int
    {
        $reader = new Reader();
        $reader->open($filePath);

        $wbsByCode = WbsItem::query()->where('project_id', $project->id)->pluck('id', 'code');
        $costCodesByCode = CostCode::query()->where('company_id', $project->company_id)->pluck('id', 'code');

        $imported = 0;
        $isHeader = true;

        foreach ($reader->getSheetIterator() as $sheet) {
            foreach ($sheet->getRowIterator() as $row) {
                $cells = $row->toArray();
                if ($isHeader) {
                    $isHeader = false;

                    continue;
                }

                if (empty($cells[0]) && empty($cells[1])) {
                    continue;
                }

                $wbsCode = isset($cells[8]) ? trim((string) $cells[8]) : '';
                $costCode = isset($cells[9]) ? trim((string) $cells[9]) : '';

                BoqItem::create([
                    'company_id' => $project->company_id,
                    'project_id' => $project->id,
                    'item_code' => trim((string) ($cells[0] ?? 'BOQ-' . ($imported + 1))),
                    'description' => trim((string) ($cells[1] ?? 'Imported Item')),
                    'unit' => trim((string) ($cells[2] ?? 'ls')),
                    'quantity' => (float) ($cells[3] ?? 1),
                    'unit_rate' => (float) ($cells[4] ?? 0),
                    'markup_percent' => (float) ($cells[5] ?? 0),
                    'wbs_item_id' => $wbsCode !== '' ? ($wbsByCode[$wbsCode] ?? null) : null,
                    'cost_code_id' => $costCode !== '' ? ($costCodesByCode[$costCode] ?? null) : null,
                    'sort_order' => $imported + 1,
                ]);

                $imported++;
            }
            break;
        }

        $reader->close();

        return $imported;
    }
}
