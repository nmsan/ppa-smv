<?php

declare(strict_types=1);

namespace App\Accounts\IO\Http\Controllers;

use App\Accounts\Entities\Models\PaymentApproval;
use App\Accounts\UseCases\AddAdvanceInteractor;
use App\Accounts\UseCases\DownloadAdvanceAgreementInteractor;
use App\Accounts\UseCases\GetAdvancesInteractor;
use App\Accounts\UseCases\PayAdvanceInteractor;
use App\Accounts\UseCases\RefundAdvanceInteractor;
use App\Accounts\UseCases\Requests\AdvanceRequest;
use App\Accounts\UseCases\Requests\MovementRequest;
use App\Accounts\UseCases\Requests\SettleAdvanceRequest;
use App\Accounts\UseCases\SettleAdvanceInteractor;
use App\Foundation\IO\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

/** Suppliers agreed with and paid ahead. Each action calls one interactor. */
class AdvanceController extends Controller
{
    public function index(Request $request, GetAdvancesInteractor $get): Response
    {
        return Inertia::render('admin/accounts/advances', $get->execute($request->user()));
    }

    public function store(Request $request, AddAdvanceInteractor $add): RedirectResponse
    {
        $advance = $add->execute($request->user(), AdvanceRequest::validateAndCreate($request->all()));

        return back()->with('success', "{$advance->supplier} added.");
    }

    public function agreement(Request $request, string $advance, DownloadAdvanceAgreementInteractor $download): HttpResponse
    {
        return AccountsController::file($download->execute($request->user(), $advance));
    }

    public function pay(Request $request, string $advance, PayAdvanceInteractor $pay): RedirectResponse
    {
        $result = $pay->execute($request->user(), $advance, MovementRequest::validateAndCreate($request->all()));

        return back()->with('success', $result instanceof PaymentApproval
            ? PaymentApprovalController::waiting($result)
            : "Advance {$result->number} recorded.");
    }

    public function refund(Request $request, string $advance, RefundAdvanceInteractor $refund): RedirectResponse
    {
        $entry = $refund->execute($request->user(), $advance, MovementRequest::validateAndCreate($request->all()));

        return back()->with('success', "Money returned: receipt {$entry->number} recorded.");
    }

    public function settle(Request $request, string $advance, SettleAdvanceInteractor $settle): RedirectResponse
    {
        $entry = $settle->execute($request->user(), $advance, SettleAdvanceRequest::validateAndCreate($request->all()));

        return back()->with('success', "Bill set against the advance in {$entry->number}.");
    }
}
