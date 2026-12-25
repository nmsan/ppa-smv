<?php

declare(strict_types=1);

namespace App\Accounts\IO\Http\Controllers;

use App\Accounts\UseCases\CloseYearInteractor;
use App\Accounts\UseCases\GetYearEndInteractor;
use App\Accounts\UseCases\RecordYearEndAdjustmentInteractor;
use App\Accounts\UseCases\Requests\ReasonRequest;
use App\Accounts\UseCases\Requests\YearEndAdjustmentRequest;
use App\Accounts\UseCases\SignOffYearInteractor;
use App\Accounts\UseCases\WithdrawYearEndAdjustmentInteractor;
use App\Foundation\IO\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Year-end adjustments, closing the year and signing it off. Each action calls one interactor. */
class YearEndController extends Controller
{
    public function index(Request $request, GetYearEndInteractor $get): Response
    {
        $year = $request->query('year');

        return Inertia::render('admin/accounts/year-end', $get->execute($request->user(), is_string($year) && ctype_digit($year) ? (int) $year : null));
    }

    public function adjust(Request $request, int $year, RecordYearEndAdjustmentInteractor $record): RedirectResponse
    {
        $entry = $record->execute($request->user(), $year, YearEndAdjustmentRequest::validateAndCreate($request->all()));

        return back()->with('success', "Year-end adjustment {$entry->number} recorded.");
    }

    public function withdraw(Request $request, string $entry, WithdrawYearEndAdjustmentInteractor $withdraw): RedirectResponse
    {
        $reversal = $withdraw->execute($request->user(), $entry, ReasonRequest::validateAndCreate($request->all()));

        return back()->with('success', "Withdrawn by {$reversal->number}.");
    }

    public function close(Request $request, int $year, CloseYearInteractor $close): RedirectResponse
    {
        $close->execute($request->user(), $year);

        return back()->with('success', 'The year is closed. Its months stay closed and its year-end adjustments are taken out on the first day of the next year.');
    }

    public function signOff(Request $request, int $year, SignOffYearInteractor $signOff): RedirectResponse
    {
        $signOff->execute($request->user(), $year);

        return back()->with('success', 'The year is signed off.');
    }
}
