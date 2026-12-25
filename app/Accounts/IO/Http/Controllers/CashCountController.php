<?php

declare(strict_types=1);

namespace App\Accounts\IO\Http\Controllers;

use App\Accounts\UseCases\GetCashCountsInteractor;
use App\Accounts\UseCases\RecordCashCountInteractor;
use App\Accounts\UseCases\Requests\CashCountRequest;
use App\Accounts\UseCases\SignOffCashCountInteractor;
use App\Foundation\Entities\Money;
use App\Foundation\IO\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Counting cash against the books. Each action calls one interactor. */
class CashCountController extends Controller
{
    public function index(Request $request, GetCashCountsInteractor $get): Response
    {
        return Inertia::render('admin/accounts/cash-counts', $get->execute($request->user()));
    }

    public function store(Request $request, RecordCashCountInteractor $record): RedirectResponse
    {
        $count = $record->execute($request->user(), CashCountRequest::validateAndCreate($request->all()));
        $difference = $count->difference_cents;

        return back()->with('success', $difference === 0
            ? 'Count recorded: it agrees with the books.'
            : 'Count recorded: '.Money::fromCents(abs($difference))->format().($difference > 0 ? ' over' : ' short').'. The books now show what was counted; the finance reviewer signs the difference off.');
    }

    public function signOff(Request $request, string $count, SignOffCashCountInteractor $signOff): RedirectResponse
    {
        $signOff->execute($request->user(), $count);

        return back()->with('success', 'Cash count signed off.');
    }
}
