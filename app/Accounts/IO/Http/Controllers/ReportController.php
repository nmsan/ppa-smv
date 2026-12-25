<?php

declare(strict_types=1);

namespace App\Accounts\IO\Http\Controllers;

use App\Accounts\UseCases\DownloadReportInteractor;
use App\Accounts\UseCases\DownloadYearlyAccountsInteractor;
use App\Accounts\UseCases\GetReportInteractor;
use App\Accounts\UseCases\Requests\ReportRequest;
use App\Accounts\UseCases\Responses\DownloadFile;
use App\Foundation\IO\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Inertia\Inertia;
use Inertia\Response;

/** The reports and their PDF and Excel copies. Each action calls one interactor. */
class ReportController extends Controller
{
    public function index(): RedirectResponse
    {
        return redirect()->route('admin.accounts.reports.show', 'income-and-expenditure');
    }

    public function show(Request $request, string $report, GetReportInteractor $get): Response
    {
        return Inertia::render('admin/accounts/reports', $get->execute($request->user(), $report, ReportRequest::validateAndCreate($request->all())));
    }

    public function download(Request $request, string $report, string $format, DownloadReportInteractor $download): HttpResponse
    {
        return self::file($download->execute($request->user(), $report, $format, ReportRequest::validateAndCreate($request->all())));
    }

    public function accounts(Request $request, int $year, string $format, DownloadYearlyAccountsInteractor $download): HttpResponse
    {
        return self::file($download->execute($request->user(), $year, $format));
    }

    /** A PDF opens in the browser; a workbook is saved. */
    private static function file(DownloadFile $file): HttpResponse
    {
        $response = AccountsController::file($file);
        if (! str_ends_with($file->filename, '.pdf')) {
            $response->headers->set('Content-Disposition', 'attachment; filename="'.addcslashes($file->filename, '"\\').'"');
        }

        return $response;
    }
}
