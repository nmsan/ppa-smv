<?php

declare(strict_types=1);

namespace App\Accounts\IO\Http\Controllers;

use App\Accounts\Entities\Models\PaymentApproval;
use App\Accounts\UseCases\AddEquipmentInteractor;
use App\Accounts\UseCases\DisposeEquipmentInteractor;
use App\Accounts\UseCases\GetEquipmentInteractor;
use App\Accounts\UseCases\HandOverEquipmentInteractor;
use App\Accounts\UseCases\Requests\DisposalRequest;
use App\Accounts\UseCases\Requests\EquipmentRequest;
use App\Accounts\UseCases\Requests\HandOverEquipmentRequest;
use App\Foundation\IO\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** The equipment register. Each action calls one interactor. */
class EquipmentController extends Controller
{
    public function index(Request $request, GetEquipmentInteractor $get): Response
    {
        return Inertia::render('admin/accounts/equipment', $get->execute($request->user()));
    }

    public function store(Request $request, AddEquipmentInteractor $add): RedirectResponse
    {
        $result = $add->execute($request->user(), EquipmentRequest::validateAndCreate($request->all()));

        return back()->with('success', $result instanceof PaymentApproval
            ? PaymentApprovalController::waiting($result)
            : "{$result->name} added to the register.");
    }

    public function handOver(Request $request, string $item, HandOverEquipmentInteractor $handOver): RedirectResponse
    {
        $equipment = $handOver->execute($request->user(), $item, HandOverEquipmentRequest::validateAndCreate($request->all()));

        return back()->with('success', "{$equipment->name} is now with {$equipment->holder}.");
    }

    public function dispose(Request $request, string $item, DisposeEquipmentInteractor $dispose): RedirectResponse
    {
        $entry = $dispose->execute($request->user(), $item, DisposalRequest::validateAndCreate($request->all()));

        return back()->with('success', 'Taken off the register'.($entry === null ? '.' : " in {$entry->number}."));
    }
}
