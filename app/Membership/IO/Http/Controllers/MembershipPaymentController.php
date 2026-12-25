<?php

declare(strict_types=1);

namespace App\Membership\IO\Http\Controllers;

use App\Accounts\UseCases\GetBooksChoicesInteractor;
use App\Foundation\IO\Http\Controllers\Controller;
use App\Membership\Entities\PaymentChannel;
use App\Membership\UseCases\ListFeesToCollectInteractor;
use App\Membership\UseCases\ListMembershipPlansInteractor;
use App\Membership\UseCases\RecordMembershipPaymentInteractor;
use App\Membership\UseCases\Requests\RecordMembershipPaymentRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Phase 1 payments: approved members are contacted by an office bearer, who
 * collects the fee by cash, bank transfer or cheque. The treasurer records it
 * here, which makes the membership active.
 */
class MembershipPaymentController extends Controller
{
    public function index(Request $request, ListFeesToCollectInteractor $fees, ListMembershipPlansInteractor $plans, GetBooksChoicesInteractor $books): Response
    {
        $search = trim((string) $request->query('search', ''));

        return Inertia::render('admin/membership-payments/index', [
            ...$fees->execute($request->user(), $search ?: null),
            'search' => $search,
            // Old register records have no agreed fee: the form suggests the plan's current fee instead.
            'plans' => $plans->execute(onlyOpen: false),
            'channels' => array_map(fn (PaymentChannel $c) => ['value' => $c->value, 'label' => $c->label()], PaymentChannel::cases()),
            // Where the fee went, once the books are open; null until then.
            'books' => $books->execute($request->user()),
        ]);
    }

    public function store(Request $request, string $member, RecordMembershipPaymentInteractor $record): RedirectResponse
    {
        $saved = $record->execute($request->user(), $member, RecordMembershipPaymentRequest::validateAndCreate($request->all()));

        return back()->with('success', "Payment recorded. {$saved->full_name} ({$saved->membership_number}) is now an active member.");
    }
}
