<?php

declare(strict_types=1);

namespace App\Events\IO\Reports;

use App\Events\UseCases\Contracts\EventPdfRenderer;
use App\Events\UseCases\Responses\RunSheetDocument;
use App\Events\UseCases\Responses\StatementDocument;
use Barryvdh\DomPDF\Facade\Pdf;

final class DompdfEventPdfRenderer implements EventPdfRenderer
{
    public function statement(StatementDocument $statement): string
    {
        return Pdf::loadView('pdf.event-statement', ['s' => $statement])->setPaper('a4', 'portrait')->output();
    }

    public function runSheet(RunSheetDocument $runSheet): string
    {
        return Pdf::loadView('pdf.event-run-sheet', ['r' => $runSheet])->setPaper('a4', 'portrait')->output();
    }
}
