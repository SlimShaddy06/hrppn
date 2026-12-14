<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Mail\PayslipMail;
use App\Models\PayrollItem;
use App\Services\Payroll\PayslipPdfService;
use Illuminate\Bus\Batchable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Mail;

class SendPayslipEmailJob implements ShouldQueue
{
    use Batchable, Queueable;

    public function __construct(
        public int $payrollItemId,
        public string $paper = 'a4',
    ) {}

    public function handle(PayslipPdfService $pdfService): void
    {
        if ($this->batch()?->cancelled()) {
            return;
        }

        /** @var PayrollItem|null $item */
        $item = PayrollItem::query()
            ->withoutGlobalScope('branch')
            ->with(['employee.user', 'payrollRun', 'branch'])
            ->find($this->payrollItemId);

        if ($item === null) {
            return;
        }

        $recipient = $item->employee->personal_email ?: $item->employee->user?->email;
        if (! is_string($recipient) || trim($recipient) === '') {
            return;
        }

        $password = $pdfService->resolvePassword($item);
        $pdfBytes = $pdfService->renderSinglePdf($item, $this->paper, $password);

        Mail::to($recipient)->send(new PayslipMail($item, $pdfBytes));
    }
}
