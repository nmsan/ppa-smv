<?php

declare(strict_types=1);

namespace App\Accounts\IO\Http\Controllers;

use App\Accounts\Entities\Models\PaymentApproval;
use App\Accounts\UseCases\ApprovePaymentInteractor;
use App\Accounts\UseCases\DownloadApprovalEvidenceInteractor;
use App\Accounts\UseCases\GetPaymentApprovalsInteractor;
use App\Accounts\UseCases\RejectPaymentInteractor;
use App\Accounts\UseCases\Requests\ReasonRequest;
use App\Accounts\UseCases\WithdrawPaymentInteractor;
use App\Foundation\Entities\Money;
use App\Foundation\IO\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

/** Payments above the approval limit. Each action calls one interactor. */
class PaymentApprovalController extends Controller
{
    /** What the treasurer is told when a payment goes to the reviewer instead of the books. */
    public static function waiting(PaymentApproval $approval): string
    {
        return 'The payment of '.Money::fromCents($approval->amount_cents)->format().' is above the approval limit, so it waits for the finance reviewer before it is entered.';
    }

    public function index(Request $request, GetPaymentApprovalsInteractor $get): Response
    {
        return Inertia::render('admin/accounts/approvals', $get->execute($request->user()));
    }

    public function evidence(Request $request, string $approval, DownloadApprovalEvidenceInteractor $download): HttpResponse
    {
        return AccountsController::file($download->execute($request->user(), $approval));
    }

    public function approve(Request $request, string $approval, ApprovePaymentInteractor $approve): RedirectResponse
    {
        $entry = $approve->execute($request->user(), $approval);

        return back()->with('success', "Approved and entered as {$entry->number}.");
    }

    public function reject(Request $request, string $approval, RejectPaymentInteractor $reject): RedirectResponse
    {
        $reject->execute($request->user(), $approval, ReasonRequest::validateAndCreate($request->all()));

        return back()->with('success', 'Payment not approved. It was not entered in the books.');
    }

    public function withdraw(Request $request, string $approval, WithdrawPaymentInteractor $withdraw): RedirectResponse
    {
        $withdraw->execute($request->user(), $approval);

        return back()->with('success', 'Payment withdrawn.');
    }
}
