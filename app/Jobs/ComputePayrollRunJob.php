<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Models\PayrollRun;
use App\Services\Payroll\PayrollRunnerService;
use Illuminate\Bus\Batchable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class ComputePayrollRunJob implements ShouldQueue
{
    use Batchable, Queueable;

    public function __construct(
        public int $payrollRunId,
        public ?int $actorId = null,
    ) {}

    public function handle(PayrollRunnerService $runner): void
    {
        if ($this->batch()?->cancelled()) {
            return;
        }

        /** @var PayrollRun|null $run */
        $run = PayrollRun::query()
            ->withoutGlobalScope('branch')
            ->find($this->payrollRunId);

        if ($run === null || $run->isLocked()) {
            return;
        }

        $runner->compute($run, $this->actorId);
    }
}
