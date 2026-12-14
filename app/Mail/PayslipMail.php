<?php

declare(strict_types=1);

namespace App\Mail;

use App\Models\PayrollItem;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class PayslipMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public PayrollItem $item,
        public string $pdfBytes,
    ) {}

    public function envelope(): Envelope
    {
        $this->item->loadMissing(['payrollRun', 'branch']);

        return new Envelope(
            subject: __('hrppn.payslip.email_subject', [
                'period' => $this->item->payrollRun->period_label,
                'branch' => $this->item->branch->code,
            ]),
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.payslip',
            with: [
                'item' => $this->item,
                'run' => $this->item->payrollRun,
                'branch' => $this->item->branch,
            ],
        );
    }

    /**
     * @return array<int, Attachment>
     */
    public function attachments(): array
    {
        $safeStaff = preg_replace('/[^A-Za-z0-9\-_]/', '_', $this->item->staff_no) ?: (string) $this->item->getKey();
        $run = $this->item->payrollRun;
        $filename = "payslip-{$safeStaff}-{$run->year}-".sprintf('%02d', $run->month).'.pdf';

        return [
            Attachment::fromData(fn (): string => $this->pdfBytes, $filename)
                ->withMime('application/pdf'),
        ];
    }
}
