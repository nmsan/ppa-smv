<?php

declare(strict_types=1);

namespace App\Membership\IO\Http\Controllers;

use App\Foundation\IO\Http\Controllers\Controller;
use App\Membership\UseCases\ApproveApplicantInteractor;
use App\Membership\UseCases\ListApplicantsInteractor;
use App\Membership\UseCases\ListMembershipPlansInteractor;
use App\Membership\UseCases\PreviewNextMembershipNumberInteractor;
use App\Membership\UseCases\Requests\ApproveApplicantRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ApplicantController extends Controller
{
    public function index(Request $request, ListApplicantsInteractor $listApplicants, PreviewNextMembershipNumberInteractor $nextNumber, ListMembershipPlansInteractor $plans): Response
    {
        return Inertia::render('admin/applicants/index', [
            'applicants' => $listApplicants->execute($request->user()),
            // A preview for the confirmation dialog; the real number is issued when approving.
            'nextNumber' => $nextNumber->execute()->value,
            'plans' => $plans->execute(onlyOpen: false),
        ]);
    }

    public function approve(Request $request, string $member, ApproveApplicantInteractor $approveApplicant): RedirectResponse
    {
        $approved = $approveApplicant->execute($request->user(), $member, ApproveApplicantRequest::validateAndCreate($request->all()));

        return back()->with('success', "{$approved->full_name} approved as {$approved->membership_number} ({$approved->category->value}). An office bearer can now collect the fee.");
    }
}
