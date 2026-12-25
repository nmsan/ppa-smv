<?php

declare(strict_types=1);

namespace App\Accounts\UseCases;

use App\Accounts\UseCases\Contracts\AccountsPdfRenderer;
use App\Accounts\UseCases\Contracts\AccountsSpreadsheetWriter;
use App\Accounts\UseCases\Exceptions\AccountsException;
use App\Accounts\UseCases\Reports\ReportBook;
use App\Accounts\UseCases\Requests\ReportRequest;
use App\Accounts\UseCases\Responses\DownloadFile;
use App\Accounts\UseCases\Responses\Report;
use App\IAM\Entities\Models\User;
use Illuminate\Support\Str;

/** A report as a PDF to print or a workbook for the auditor, with the same figures as the page. */
final readonly class DownloadReportInteractor
{
    public const PDF = 'pdf';

    public const XLSX = 'xlsx';

    public function __construct(
        private GetReportInteractor $get,
        private ReportBook $book,
        private AccountsPdfRenderer $pdf,
        private AccountsSpreadsheetWriter $spreadsheet,
    ) {}

    public function execute(User $user, string $key, string $format, ReportRequest $request): DownloadFile
    {
        $this->get->ensureCanSee($user, $key);
        $report = $this->book->make($key, $request);

        return $this->file($format, Str::slug($report->title.' '.$report->period), $report->title.', '.$report->period, $report);
    }

    public function file(string $format, string $name, string $title, Report ...$reports): DownloadFile
    {
        return match ($format) {
            self::PDF => new DownloadFile("{$name}.pdf", 'application/pdf', $this->pdf->reports($title, ...$reports)),
            self::XLSX => new DownloadFile("{$name}.xlsx", 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', $this->spreadsheet->reports(...$reports)),
            default => throw AccountsException::reportNotFound(),
        };
    }
}
