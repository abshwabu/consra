<?php

namespace App\Filament\Widgets;

use App\Models\ApprovalRequest;
use App\Models\ClientInvoice;
use App\Models\Project;
use App\Models\ProjectRisk;
use App\Support\Date\EthiopianDate;
use Filament\Widgets\StatsOverviewWidget as BaseWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class ErpStatsOverviewWidget extends BaseWidget
{
    protected static ?int $sort = 1;

    protected function getStats(): array
    {
        $projectCount = Project::query()->count();
        $contractValue = (float) Project::query()->sum('contract_value');
        $avgProgress = round((float) Project::query()->avg('progress_percent'), 1);
        $openRisks = ProjectRisk::query()->whereNotIn('status', ['closed'])->count();
        $pendingApprovals = ApprovalRequest::query()->where('status', 'pending')->count();
        $openReceivables = (float) ClientInvoice::query()
            ->whereNotIn('status', ['paid', 'cancelled'])
            ->selectRaw('COALESCE(SUM(net_receivable - received_amount), 0) as open_ar')
            ->value('open_ar');

        $dates = EthiopianDate::dualDisplay(now());

        return [
            Stat::make('Active Projects', (string) $projectCount)
                ->description("Avg progress: {$avgProgress}%")
                ->color('primary'),
            Stat::make('Total Contract Value', 'ETB ' . number_format($contractValue, 2))
                ->description('Open AR: ETB ' . number_format($openReceivables, 2))
                ->color('success'),
            Stat::make('Open Risks & Approvals', "{$openRisks} Risks / {$pendingApprovals} Approvals")
                ->description($dates['ethiopian_human'] . ' (' . $dates['gregorian'] . ')')
                ->color($openRisks > 0 ? 'warning' : 'success'),
        ];
    }
}
