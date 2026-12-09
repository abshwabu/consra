<?php

namespace App\Console\Commands;

use App\Services\ReportingService;
use Illuminate\Console\Command;

class RunScheduledReportsCommand extends Command
{
    protected $signature = 'reports:run-scheduled';

    protected $description = 'Generate and email due scheduled reports';

    public function handle(ReportingService $reportingService): int
    {
        $sent = $reportingService->runScheduledReports();
        $this->info("Dispatched {$sent} scheduled report emails.");

        return self::SUCCESS;
    }
}
