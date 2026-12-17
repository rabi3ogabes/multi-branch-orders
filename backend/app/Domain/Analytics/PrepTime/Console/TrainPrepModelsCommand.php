<?php

namespace App\Domain\Analytics\PrepTime\Console;

use App\Domain\Analytics\PrepTime\PrepModelTrainer;
use App\Domain\Branches\Models\Branch;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

/**
 * Retrains the v2 prep-time model of every active branch (or one), and
 * activates or retires it per branch. Scheduled nightly at 03:45.
 */
class TrainPrepModelsCommand extends Command
{
    protected $signature = 'prep:train {--branch= : Train only this branch (id)}';

    protected $description = 'Retrain the per-branch prep-time model (v2) on recent order history';

    public function handle(PrepModelTrainer $trainer): int
    {
        $only = $this->option('branch');
        if ($only !== null && ! ctype_digit((string) $only)) {
            $this->error('--branch must be a numeric branch id.');

            return self::FAILURE;
        }

        $branches = Branch::withoutGlobalScopes()
            ->when($only !== null, fn ($query) => $query->whereKey((int) $only), fn ($query) => $query->where('is_active', true))
            ->orderBy('id')
            ->get();

        if ($only !== null && $branches->isEmpty()) {
            $this->error("Branch {$only} not found.");

            return self::FAILURE;
        }

        $summary = ['branches' => 0, 'activated' => 0, 'thin_data' => 0, 'not_better' => 0];
        foreach ($branches as $branch) {
            $model = $trainer->train($branch);
            $summary['branches']++;
            $summary[$model->status->value]++;

            $this->line(sprintf(
                '#%d %s: %s, %d samples, MAE v1 %s → v2 %s',
                $branch->id,
                $branch->name_en,
                $model->status->value,
                $model->samples,
                $model->mae_v1 === null ? '—' : number_format($model->mae_v1, 2),
                $model->mae_v2 === null ? '—' : number_format($model->mae_v2, 2),
            ));
        }

        Log::info('prep:train finished', $summary);
        $this->info(sprintf(
            'Trained %d branch(es): %d activated, %d thin data, %d not better than v1.',
            $summary['branches'], $summary['activated'], $summary['thin_data'], $summary['not_better'],
        ));

        return self::SUCCESS;
    }
}
