<?php

declare(strict_types=1);

namespace App\Events\UseCases\Contracts;

use App\Events\UseCases\Responses\RunSheetDocument;
use App\Events\UseCases\Responses\StatementDocument;

/** Draws an event's papers as PDFs: the statement for the committee, the run sheet for the day. */
interface EventPdfRenderer
{
    public function statement(StatementDocument $statement): string;

    public function runSheet(RunSheetDocument $runSheet): string;
}
