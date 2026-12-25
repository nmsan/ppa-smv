<?php

declare(strict_types=1);

namespace App\Accounts\IO\Http\Controllers;

use App\Accounts\UseCases\CloseMonthInteractor;
use App\Accounts\UseCases\GetMonthsInteractor;
use App\Accounts\UseCases\Periods;
use App\Accounts\UseCases\ReopenMonthInteractor;
use App\Accounts\UseCases\Requests\ReasonRequest;
use App\Accounts\UseCases\SignOffMonthInteractor;
use App\Foundation\IO\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Closing months, signing them off and reopening them. Each action calls one interactor. */
class MonthController extends Controller
{
    public function index(Request $request, GetMonthsInteractor $get): Response
    {
        return Inertia::render('admin/accounts/months', $get->execute($request->user()));
    }

    public function close(Request $request, string $month, CloseMonthInteractor $close): RedirectResponse
    {
        $period = $close->execute($request->user(), Periods::parse($month) ?? abort(404));

        return back()->with('success', Periods::label($period->month).' closed. Nothing can now be dated in it.');
    }

    public function signOff(Request $request, string $month, SignOffMonthInteractor $signOff): RedirectResponse
    {
        $period = $signOff->execute($request->user(), Periods::parse($month) ?? abort(404));

        return back()->with('success', Periods::label($period->month).' signed off.');
    }

    public function reopen(Request $request, string $month, ReopenMonthInteractor $reopen): RedirectResponse
    {
        $period = $reopen->execute($request->user(), Periods::parse($month) ?? abort(404), ReasonRequest::validateAndCreate($request->all()));

        return back()->with('success', Periods::label($period->month).' reopened.');
    }
}
