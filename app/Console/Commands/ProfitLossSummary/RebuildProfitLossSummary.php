<?php

declare(strict_types=1);

namespace App\Console\Commands\ProfitLossSummary;

use App\Models\Pos\ProfitLoss\ProfitLossSummary;
use App\Services\Pos\Report\ProfitLoss\ProfitLossSummaryService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;

class RebuildProfitLossSummary extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    #[\Override]
    protected $signature = 'profit-loss:rebuild
        {--full : Full rebuild from scratch}
        {--from= : Recalculate only the period starting on this date (Y-m-d), together with --to}
        {--to= : Last date of the period (Y-m-d)}
        {--dry-run : With --from and --to, show the new totals without saving them}';

    /**
     * The console command description.
     *
     * @var string
     */
    #[\Override]
    protected $description = 'Rebuild profit loss summary table from scratch';

    /**
     * Execute the console command.
     */
    public function handle(ProfitLossSummaryService $service): int
    {
        if ($this->option('from') || $this->option('to') || $this->option('dry-run')) {
            return $this->recalculatePeriod($service);
        }

        if ($this->option('full')) {
            // ⚠️ Only use once (first time setup)
            $this->warn('Full rebuild started — this may take a while...');
            ProfitLossSummary::query()->truncate();
            $service->rebuildAll();
            $this->info('Full rebuild done!');
        } else {
            // ✅ Daily scheduled sync (only missing + updated)
            $this->info('Syncing missing records...');
            $service->rebuildAll();

            $this->info('Syncing updated records...');
            $service->syncUpdated();

            $this->info('Incremental sync done!');
        }

        return self::SUCCESS;
    }

    private function recalculatePeriod(ProfitLossSummaryService $service): int
    {
        $validator = Validator::make($this->options(), [
            'from' => ['required', 'date_format:Y-m-d'],
            'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from'],
            'full' => ['declined'],
        ]);

        if ($validator->fails()) {
            $this->error($validator->errors()->first());

            return self::FAILURE;
        }

        $dryRun = (bool) $this->option('dry-run');
        $totals = $service->recalculatePeriod($this->option('from'), $this->option('to'), $dryRun);

        $this->table(['', 'Rows', 'Sale', 'Purchase', 'Profit'], [
            ['Before', ...array_values($totals['before'])],
            ['After', ...array_values($totals['after'])],
        ]);
        $this->info($dryRun ? 'Preview only, nothing was saved.' : 'Period recalculated.');

        return self::SUCCESS;
    }
}
