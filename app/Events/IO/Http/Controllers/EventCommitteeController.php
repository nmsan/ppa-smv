<?php

declare(strict_types=1);

namespace App\Events\IO\Http\Controllers;

use App\Events\UseCases\AddCommitteeMemberInteractor;
use App\Events\UseCases\ChangeCommitteeResponsibilityInteractor;
use App\Events\UseCases\GetEventCommitteeInteractor;
use App\Events\UseCases\RemoveCommitteeMemberInteractor;
use App\Events\UseCases\Requests\CommitteeMemberRequest;
use App\Events\UseCases\Requests\CommitteeResponsibilityRequest;
use App\Events\UseCases\Requests\RemoveCommitteeMemberRequest;
use App\Foundation\IO\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** An event's Committee tab: the members organising it. Each action calls one interactor. */
class EventCommitteeController extends Controller
{
    public function index(Request $request, string $event, GetEventCommitteeInteractor $get): Response
    {
        return Inertia::render('admin/events/committee', $get->execute($request->user(), $event, $request->string('search')->toString()));
    }

    public function store(Request $request, string $event, AddCommitteeMemberInteractor $add): RedirectResponse
    {
        $row = $add->execute($request->user(), $event, CommitteeMemberRequest::validateAndCreate($request->all()));

        return to_route('admin.events.committee', $event)->with('success', "{$row->member->full_name} is on the committee.");
    }

    public function update(Request $request, string $event, string $member, ChangeCommitteeResponsibilityInteractor $change): RedirectResponse
    {
        $change->execute($request->user(), $event, $member, CommitteeResponsibilityRequest::validateAndCreate($request->all()));

        return back()->with('success', 'Saved.');
    }

    public function destroy(Request $request, string $event, string $member, RemoveCommitteeMemberInteractor $remove): RedirectResponse
    {
        $data = RemoveCommitteeMemberRequest::validateAndCreate($request->all());
        $moved = $remove->execute($request->user(), $event, $member, $data);

        $tasks = $moved === 1 ? '1 open task' : "{$moved} open tasks";
        $message = match (true) {
            $moved === 0 => 'Removed from the committee.',
            $data->reassignTo !== null => "Removed from the committee. Their {$tasks} went to the person you chose.",
            default => "Removed from the committee. Their {$tasks} now have nobody.",
        };

        return back()->with('success', $message);
    }
}
