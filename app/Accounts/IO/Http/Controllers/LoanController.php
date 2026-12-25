<?php

declare(strict_types=1);

namespace App\Accounts\IO\Http\Controllers;

use App\Accounts\Entities\Models\PaymentApproval;
use App\Accounts\UseCases\ForgiveLoanInteractor;
use App\Accounts\UseCases\GetLoansInteractor;
use App\Accounts\UseCases\RecordLoanInteractor;
use App\Accounts\UseCases\RepayLoanInteractor;
use App\Accounts\UseCases\Requests\ForgiveLoanRequest;
use App\Accounts\UseCases\Requests\LoanRequest;
use App\Accounts\UseCases\Requests\MovementRequest;
use App\Foundation\Entities\Money;
use App\Foundation\IO\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Loans to the association. Each action calls one interactor. */
class LoanController extends Controller
{
    public function index(Request $request, GetLoansInteractor $get): Response
    {
        return Inertia::render('admin/accounts/loans', $get->execute($request->user()));
    }

    public function store(Request $request, RecordLoanInteractor $record): RedirectResponse
    {
        $loan = $record->execute($request->user(), LoanRequest::validateAndCreate($request->all()));

        return back()->with('success', "Loan from {$loan->lender} recorded.");
    }

    public function repay(Request $request, string $loan, RepayLoanInteractor $repay): RedirectResponse
    {
        $result = $repay->execute($request->user(), $loan, MovementRequest::validateAndCreate($request->all()));

        return back()->with('success', $result instanceof PaymentApproval
            ? PaymentApprovalController::waiting($result)
            : "Repayment {$result->number} recorded.");
    }

    public function forgive(Request $request, string $loan, ForgiveLoanInteractor $forgive): RedirectResponse
    {
        $entry = $forgive->execute($request->user(), $loan, ForgiveLoanRequest::validateAndCreate($request->all()));

        $forgiven = Money::fromCents((int) $entry->lines->where('amount_cents', '>', 0)->sum('amount_cents'))->format();

        return back()->with('success', "{$forgiven} forgiven: entered as a donation in {$entry->number}.");
    }
}
