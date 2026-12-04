<?php

declare(strict_types=1);

namespace App\Membership\IO\Http\Controllers;

use App\Foundation\IO\Http\Controllers\Controller;
use App\Membership\Entities\MembershipCategory;
use App\Membership\Entities\MembershipStatus;
use App\Membership\UseCases\AddMemberInteractor;
use App\Membership\UseCases\BatchAccess;
use App\Membership\UseCases\CorrectMemberInteractor;
use App\Membership\UseCases\GetMemberForCorrectionInteractor;
use App\Membership\UseCases\ListMembersInteractor;
use App\Membership\UseCases\Requests\AddMemberRequest;
use App\Membership\UseCases\Requests\CorrectMemberRequest;
use App\Membership\UseCases\Requests\ListMembersRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** The member list with search, filters and server-side pagination, and the secretary's add and edit forms. */
class MemberController extends Controller
{
    public function index(Request $request, ListMembersInteractor $list, BatchAccess $access): Response
    {
        $query = ListMembersRequest::validateAndCreate($request->query());

        return Inertia::render('admin/members/index', [
            ...$list->execute($request->user(), $query),
            'canEdit' => $access->canEditMembers($request->user()),
            'filters' => [
                'search' => $query->search ?? '',
                'status' => $query->status ?? '',
                'category' => $query->category ?? '',
                'batch' => $query->batch ? (string) $query->batch : '',
                'source' => $query->source ?? '',
                'country' => $query->country ?? '',
                'sort' => $query->sort,
                'direction' => $query->direction,
                'per_page' => $query->perPage,
            ],
            'statuses' => array_map(fn (MembershipStatus $s) => $s->value, MembershipStatus::cases()),
            'categories' => array_map(fn (MembershipCategory $c) => $c->value, MembershipCategory::cases()),
        ]);
    }

    public function store(Request $request, AddMemberInteractor $add): RedirectResponse
    {
        $member = $add->execute($request->user(), AddMemberRequest::validateAndCreate($request->all()));

        return back()->with('success', $member->membership_number
            ? "{$member->full_name} is added as {$member->membership_number}. The treasurer can now record their fee."
            : "{$member->full_name} is added and is waiting under Applicants for approval.");
    }

    /** The current details for the edit form, fetched when it opens. */
    public function show(Request $request, string $member, GetMemberForCorrectionInteractor $get): JsonResponse
    {
        return response()->json($get->execute($request->user(), $member));
    }

    public function update(Request $request, string $member, CorrectMemberInteractor $correct): RedirectResponse
    {
        $saved = $correct->execute($request->user(), $member, CorrectMemberRequest::validateAndCreate($request->all()));

        return back()->with('success', "{$saved->full_name}'s record is saved.");
    }
}
