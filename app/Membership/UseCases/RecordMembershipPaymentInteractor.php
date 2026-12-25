<?php

declare(strict_types=1);

namespace App\Membership\UseCases;

use App\Accounts\UseCases\PlatformPostings;
use App\Foundation\Entities\Money;
use App\IAM\Entities\Models\User;
use App\IAM\Entities\Role;
use App\Membership\Entities\Models\Member;
use App\Membership\Entities\Models\MembershipPayment;
use App\Membership\UseCases\Contracts\Notifier;
use App\Membership\UseCases\Exceptions\MembershipException;
use App\Membership\UseCases\Requests\RecordMembershipPaymentRequest;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * An office bearer collected the fee (cash, bank transfer, cheque...) and the
 * treasurer records it. Recording it makes the membership active, and, once
 * the books are open, enters it in them with the account it went to.
 */
final readonly class RecordMembershipPaymentInteractor
{
    public function __construct(private Notifier $notifier, private PlatformPostings $postings) {}

    public function execute(User $user, string $memberId, RecordMembershipPaymentRequest $request): Member
    {
        if (! $user->holds(Role::Treasurer, Role::SuperAdmin)) {
            throw MembershipException::onlyTreasurer();
        }

        $amount = Money::fromCents($request->amountCents());

        $member = DB::transaction(function () use ($user, $memberId, $request, $amount): Member {
            $member = Member::query()->lockForUpdate()->find($memberId) ?? throw MembershipException::memberNotFound();

            $payment = MembershipPayment::recordFor(
                $member, $amount, $request->channel, CarbonImmutable::parse($request->receivedOn),
                $request->reference, $request->note, $user,
            );
            $member->activate();
            $member->save();
            $payment->save();
            $this->postings->fee($payment->setRelation('member', $member), $user, $request->moneyAccountId);

            return $member;
        });

        $this->notifier->notifyMember($member->id, 'membership.paid', [
            'membership_number' => $member->membership_number,
            'amount' => $amount->format(),
        ]);

        return $member;
    }
}
