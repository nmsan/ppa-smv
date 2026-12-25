<?php

declare(strict_types=1);

namespace App\Fundraising\IO\Http\Controllers;

use App\Accounts\UseCases\GetBooksChoicesInteractor;
use App\Foundation\IO\Http\Controllers\Controller;
use App\Fundraising\UseCases\CreateSupporterInteractor;
use App\Fundraising\UseCases\GetSupporterAccountInteractor;
use App\Fundraising\UseCases\LinkSupporterToMemberInteractor;
use App\Fundraising\UseCases\ListFundraisingEventsInteractor;
use App\Fundraising\UseCases\ListSupportersInteractor;
use App\Fundraising\UseCases\RecordContributionInteractor;
use App\Fundraising\UseCases\RenameFundraisingEventInteractor;
use App\Fundraising\UseCases\Requests\LinkSupporterRequest;
use App\Fundraising\UseCases\Requests\RecordContributionRequest;
use App\Fundraising\UseCases\Requests\RenameFundraisingEventRequest;
use App\Fundraising\UseCases\Requests\SupporterDetailsRequest;
use App\Fundraising\UseCases\Requests\VoidContributionRequest;
use App\Fundraising\UseCases\UpdateSupporterInteractor;
use App\Fundraising\UseCases\VoidContributionInteractor;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Supporter accounts (sponsors and donors), for the treasurer and super admins. Each action calls one interactor. */
class SupporterController extends Controller
{
    public function index(Request $request, ListSupportersInteractor $supporters, ListFundraisingEventsInteractor $events): Response
    {
        return Inertia::render('admin/supporters/index', [
            'supporters' => $supporters->execute($request->user()),
            'events' => $events->execute($request->user()),
        ]);
    }

    public function show(Request $request, string $supporter, GetSupporterAccountInteractor $account, ListFundraisingEventsInteractor $events, GetBooksChoicesInteractor $books): Response
    {
        return Inertia::render('admin/supporters/show', [
            'account' => $account->execute($request->user(), $supporter),
            'events' => $events->execute($request->user()),
            'today' => now()->toDateString(),
            // Where the money went and whose it is, once the books are open; null until then.
            'books' => $books->execute($request->user()),
        ]);
    }

    public function store(Request $request, CreateSupporterInteractor $create): RedirectResponse
    {
        $supporter = $create->execute($request->user(), SupporterDetailsRequest::validateAndCreate($request->all()));

        return to_route('admin.supporters.show', $supporter->id)->with('success', "{$supporter->name} added. Record their first contribution below.");
    }

    public function update(Request $request, string $supporter, UpdateSupporterInteractor $update): RedirectResponse
    {
        $update->execute($request->user(), $supporter, SupporterDetailsRequest::validateAndCreate($request->except('membership_number')));

        return back()->with('success', 'Details saved.');
    }

    public function link(Request $request, string $supporter, LinkSupporterToMemberInteractor $link): RedirectResponse
    {
        $linked = $link->execute($request->user(), $supporter, LinkSupporterRequest::validateAndCreate($request->all()));

        return back()->with('success', $linked->member_id ? 'Linked to the member. Their batch now shows on the public pages.' : 'No longer linked to a member.');
    }

    public function contribute(Request $request, string $supporter, RecordContributionInteractor $record): RedirectResponse
    {
        $contribution = $record->execute($request->user(), $supporter, RecordContributionRequest::validateAndCreate($request->all()));

        return back()->with('success', ucfirst($contribution->type->value).' recorded.');
    }

    public function void(Request $request, string $contribution, VoidContributionInteractor $void): RedirectResponse
    {
        $void->execute($request->user(), $contribution, VoidContributionRequest::validateAndCreate($request->all()));

        return back()->with('success', 'Contribution voided. It stays in the history but no longer counts.');
    }

    public function renameEvent(Request $request, string $event, RenameFundraisingEventInteractor $rename): RedirectResponse
    {
        $rename->execute($request->user(), $event, RenameFundraisingEventRequest::validateAndCreate($request->all()));

        return back()->with('success', 'Event updated.');
    }
}
