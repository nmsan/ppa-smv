<?php

declare(strict_types=1);

namespace App\Accounts\UseCases;

use App\Accounts\UseCases\Reports\ReportBook;
use App\Accounts\UseCases\Responses\DownloadFile;
use App\IAM\Entities\Models\User;
use Illuminate\Support\Str;

/**
 * The yearly accounts as one document for the committee and the AGM: the
 * accounting policies, receipts and payments, income and expenditure, the
 * balance sheet and the fund statements. Marked as a draft until the year
 * is closed.
 */
final readonly class DownloadYearlyAccountsInteractor
{
    public function __construct(private AccountsAccess $access, private Years $years, private YearEnd $yearEnd, private ReportBook $book, private DownloadReportInteractor $files) {}

    public function execute(User $user, int $startYear, string $format): DownloadFile
    {
        $this->access->ensureCanSeeReports($user);
        $year = $this->years->starting($startYear);
        $draft = $this->yearEnd->isClosed($year) ? '' : 'Draft ';
        $title = "{$draft}accounts for the ".lcfirst($year->title());

        return $this->files->file($format, Str::slug("{$draft}accounts {$year->label()}"), ucfirst($title), ...$this->book->accounts($year));
    }
}
