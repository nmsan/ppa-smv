<?php

declare(strict_types=1);

namespace App\Accounts\IO\Http\Controllers;

use App\Accounts\UseCases\ExportEventFundPdfInteractor;
use App\Accounts\UseCases\GetEventFundInteractor;
use App\Foundation\IO\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

/** An event's fund: its money as the books see it. */
class EventFundController extends Controller
{
    public function show(Request $request, string $event, GetEventFundInteractor $get): Response
    {
        return Inertia::render('admin/accounts/event-fund', $get->execute($request->user(), $event));
    }

    public function pdf(Request $request, string $event, ExportEventFundPdfInteractor $export): HttpResponse
    {
        return AccountsController::file($export->execute($request->user(), $event));
    }
}
