<?php

declare(strict_types=1);

namespace App\Membership\IO\Http\Controllers;

use App\Events\UseCases\ListMemberTicketsInteractor;
use App\Events\UseCases\ListMyEventTasksInteractor;
use App\Events\UseCases\Requests\TaskStatusRequest;
use App\Events\UseCases\UpdateMyTaskStatusInteractor;
use App\Foundation\IO\Http\Controllers\Controller;
use App\Fundraising\UseCases\GetMemberGivingInteractor;
use App\Membership\UseCases\ClaimRegisterRecordInteractor;
use App\Membership\UseCases\GetMyMembershipInteractor;
use App\Membership\UseCases\ListMembershipPlansInteractor;
use App\Membership\UseCases\Requests\ClaimRegisterRecordRequest;
use App\Membership\UseCases\Requests\SubmitApplicationRequest;
use App\Membership\UseCases\Requests\UpdateMyDetailsRequest;
use App\Membership\UseCases\SubmitApplicationInteractor;
use App\Membership\UseCases\UpdateMyDetailsInteractor;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** "My membership": join, check approval, or keep your details up to date. One page for every stage. */
class MyMembershipController extends Controller
{
    public function show(Request $request, GetMyMembershipInteractor $getMyMembership, GetMemberGivingInteractor $giving, ListMembershipPlansInteractor $plans, ListMemberTicketsInteractor $tickets, ListMyEventTasksInteractor $tasks): Response
    {
        $membership = $getMyMembership->execute($request->user());

        return Inertia::render('member/my-membership', [
            'membership' => $membership,
            // What they have given, once the treasurer links their supporter account to their membership.
            'giving' => $membership ? $giving->execute($membership->id) : null,
            // Tickets they bought, by event, to open or share before the day.
            'events' => $membership ? $tickets->execute($membership->id) : [],
            // Work given to them on event committees; empty when they are on none.
            'event_tasks' => $membership ? $tasks->execute($membership->id) : [],
            'today' => now()->toDateString(),
            // The plans someone can ask for, with today's fee.
            'plans' => $plans->execute(),
        ]);
    }

    public function apply(Request $request, SubmitApplicationInteractor $submitApplication): RedirectResponse
    {
        $submitApplication->execute($request->user(), SubmitApplicationRequest::validateAndCreate($request->all()));

        return to_route('my-membership')->with('success', 'Request sent. The committee will review it, and an office bearer will contact you about the fee.');
    }

    public function update(Request $request, UpdateMyDetailsInteractor $updateMyDetails): RedirectResponse
    {
        $updateMyDetails->execute($request->user(), UpdateMyDetailsRequest::validateAndCreate($request->all()));

        return to_route('my-membership')->with('success', 'Your details are saved.');
    }

    public function taskStatus(Request $request, string $task, UpdateMyTaskStatusInteractor $update): RedirectResponse
    {
        $saved = $update->execute($request->user(), $task, TaskStatusRequest::validateAndCreate($request->all()));

        return back()->with('success', match ($saved->status->value) {
            'done' => 'Marked done.',
            'doing' => 'Marked as started.',
            default => 'Moved back to to do.',
        });
    }

    public function claim(Request $request, ClaimRegisterRecordInteractor $claim): RedirectResponse
    {
        $member = $claim->execute($request->user(), ClaimRegisterRecordRequest::validateAndCreate($request->all()));

        return to_route('my-membership')->with('success', "Welcome back! Your account is now linked to membership {$member->membership_number}. Please check your details below.");
    }
}
