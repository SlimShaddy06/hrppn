<?php

declare(strict_types=1);

namespace App\Exports\Bank;

use App\Models\PayrollRun;

/**
 * Placeholder interface for future IBG / GIRO bank payment file formats.
 * Bank file export implementation is intentionally out of current scope.
 */
interface BankExportFormat
{
    public function code(): string;

    public function label(): string;

    public function generate(PayrollRun $run): string;
}
