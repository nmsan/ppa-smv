<?php

declare(strict_types=1);

namespace App\Events\IO\Http\Controllers;

use App\Events\UseCases\AdmitTicketInteractor;
use App\Events\UseCases\GetGateInteractor;
use App\Events\UseCases\Requests\AdmitTicketRequest;
use App\Events\UseCases\Requests\GateSearchRequest;
use App\Foundation\IO\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** The entrance scanner. Outside /admin, as committee members do not use the admin portal. */
class GateController extends Controller
{
    public function show(Request $request, string $event, GetGateInteractor $get): Response
    {
        return Inertia::render('events/gate', $get->execute($request->user(), $event, GateSearchRequest::validateAndCreate($request->query())));
    }

    public function admit(Request $request, string $event, AdmitTicketInteractor $admit): RedirectResponse
    {
        $ticket = $admit->execute($request->user(), $event, AdmitTicketRequest::validateAndCreate($request->all()));
        $ticket->loadMissing(['type', 'sale']);
        $type = $ticket->type->people > 1 ? "{$ticket->type->name}, {$ticket->place} of {$ticket->type->people}" : $ticket->type->name;
        $holder = $ticket->holder_name ?? $ticket->sale->buyer_name;

        return back()->with('success', "{$ticket->label()} admitted: {$type}, {$holder}.");
    }
}
