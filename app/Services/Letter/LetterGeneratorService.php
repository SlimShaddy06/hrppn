<?php

declare(strict_types=1);

namespace App\Services\Letter;

use App\Enums\DocumentCategory;
use App\Models\EmployeeDocument;
use App\Models\Employment;
use App\Models\GeneratedLetter;
use App\Models\LetterTemplate;
use App\Support\MoneyHelper;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class LetterGeneratorService
{
    public function generate(
        Employment $employment,
        LetterTemplate $template,
        string $locale = 'ms',
        ?CarbonInterface $issuedDate = null,
        bool $attachToPersonnelFile = true,
    ): GeneratedLetter {
        $employment->loadMissing(['branch', 'employee', 'department', 'position', 'grade']);
        $date = $issuedDate !== null ? CarbonImmutable::instance($issuedDate) : CarbonImmutable::now('Asia/Kuala_Lumpur');

        return DB::transaction(function () use ($employment, $template, $locale, $date, $attachToPersonnelFile): GeneratedLetter {
            $seq = GeneratedLetter::query()
                ->withoutGlobalScope('branch')
                ->where('branch_id', $employment->branch_id)
                ->whereYear('issued_date', $date->year)
                ->count() + 1;

            $refNo = sprintf('%s/HR/%04d/%04d', $employment->branch->code, $date->year, $seq);

            $placeholders = [
                '{{nama}}' => $employment->employee->full_name,
                '{{no_kp}}' => $employment->employee->ic_no ?? '-',
                '{{no_staf}}' => $employment->staff_no,
                '{{jawatan}}' => $employment->position->localized_name ?? '-',
                '{{jabatan}}' => $employment->department->localized_name ?? '-',
                '{{gred}}' => $employment->grade->code ?? '-',
                '{{cawangan}}' => $employment->branch->name,
                '{{kod_cawangan}}' => $employment->branch->code,
                '{{gaji}}' => MoneyHelper::formatCents($employment->current_basic_salary_sen),
                '{{tarikh_lantikan}}' => $employment->joined_at->format('d/m/Y'),
                '{{tarikh}}' => $date->format('d/m/Y'),
                '{{no_rujukan}}' => $refNo,
            ];

            $rawSubject = $locale === 'en' ? $template->subject_en : $template->subject_ms;
            $rawBody = $locale === 'en' ? $template->body_en : $template->body_ms;

            $subject = strtr($rawSubject, $placeholders);
            $body = strtr($rawBody, $placeholders);

            $pdfBytes = Pdf::loadView('letters.letter-pdf', [
                'branch' => $employment->branch,
                'referenceNo' => $refNo,
                'issuedDate' => $date,
                'subject' => $subject,
                'bodyHtml' => nl2br(e($body)),
                'locale' => $locale,
            ])->setPaper('a4', 'portrait')->output();

            $safeRef = preg_replace('/[^A-Za-z0-9\-_]/', '_', $refNo) ?: 'letter';
            $pdfPath = "letters/{$employment->branch_id}/{$safeRef}.pdf";
            Storage::disk('private')->put($pdfPath, $pdfBytes);

            /** @var GeneratedLetter $letter */
            $letter = GeneratedLetter::query()->create([
                'branch_id' => $employment->branch_id,
                'letter_template_id' => $template->getKey(),
                'employment_id' => $employment->getKey(),
                'employee_id' => $employment->employee_id,
                'reference_no' => $refNo,
                'locale' => $locale,
                'subject' => $subject,
                'body_rendered' => $body,
                'issued_date' => $date->toDateString(),
                'pdf_path' => $pdfPath,
                'pdf_disk' => 'private',
            ]);

            if ($attachToPersonnelFile) {
                $docCategory = $template->code === 'OFFER'
                    ? DocumentCategory::OfferLetter
                    : DocumentCategory::Other;

                EmployeeDocument::query()->create([
                    'branch_id' => $employment->branch_id,
                    'employee_id' => $employment->employee_id,
                    'category' => $docCategory,
                    'title' => "{$subject} ({$refNo})",
                    'original_filename' => "{$safeRef}.pdf",
                    'file_path' => $pdfPath,
                    'disk' => 'private',
                    'mime_type' => 'application/pdf',
                    'file_size' => strlen($pdfBytes),
                ]);
            }

            return $letter;
        });
    }
}
