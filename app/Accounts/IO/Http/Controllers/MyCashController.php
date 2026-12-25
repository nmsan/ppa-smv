<?php

declare(strict_types=1);

namespace App\Accounts\IO\Http\Controllers;

use App\Accounts\UseCases\CancelHandoverInteractor;
use App\Accounts\UseCases\ConfirmHandoverInteractor;
use App\Accounts\UseCases\GetMyCashInteractor;
use App\Accounts\UseCases\Requests\HandoverRequest;
use App\Accounts\UseCases\StartHandoverInteractor;
use App\Foundation\Entities\Money;
use App\Foundation\IO\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** A collector's cash and handovers. Each action calls one interactor. */
class MyCashController extends Controller
{
    public function index(Request $request, GetMyCashInteractor $get): Response
    {
        return Inertia::render('admin/my-cash', $get->execute($request->user()));
    }

    public function start(Request $request, StartHandoverInteractor $start): RedirectResponse
    {
        $handover = $start->execute($request->user(), HandoverRequest::validateAndCreate($request->all()));

        return back()->with('success', 'Handover of '.Money::fromCents($handover->amount_cents)->format().' to '.$handover->to->name.' noted. It is entered in the books once they confirm it.');
    }

    public function confirm(Request $request, string $handover, ConfirmHandoverInteractor $confirm): RedirectResponse
    {
        $confirmed = $confirm->execute($request->user(), $handover);

        return back()->with('success', 'Received '.Money::fromCents($confirmed->amount_cents)->format().' from '.$confirmed->from->name.'.');
    }

    public function cancel(Request $request, string $handover, CancelHandoverInteractor $cancel): RedirectResponse
    {
        $cancel->execute($request->user(), $handover);

        return back()->with('success', 'Handover cancelled.');
    }
}
