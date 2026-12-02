<?php

declare(strict_types=1);

namespace App\Membership\IO\Http\Controllers;

use App\Foundation\IO\Http\Controllers\Controller;
use App\Membership\UseCases\ListMembershipPlansInteractor;
use App\Membership\UseCases\Requests\UpdateMembershipPlanRequest;
use App\Membership\UseCases\UpdateMembershipPlanInteractor;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** The treasurer sets the annual and life membership fees shown on the website and used for new requests. */
class MembershipPlanController extends Controller
{
    public function index(ListMembershipPlansInteractor $plans): Response
    {
        return Inertia::render('admin/membership-plans/index', ['plans' => $plans->execute(onlyOpen: false)]);
    }

    public function update(Request $request, string $category, UpdateMembershipPlanInteractor $update): RedirectResponse
    {
        $saved = $update->execute($request->user(), $category, UpdateMembershipPlanRequest::validateAndCreate($request->all()));

        return back()->with('success', "{$saved->name} saved. New requests use {$saved->fee()->format()}.");
    }
}
