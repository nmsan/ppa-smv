<?php

declare(strict_types=1);

namespace App\Membership\Entities\Models;

use App\Foundation\Entities\Money;
use App\IAM\Entities\Models\User;
use App\Membership\Entities\MembershipCategory;
use App\Membership\Entities\PaymentChannel;
use App\Membership\UseCases\Exceptions\MembershipException;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * A membership fee an office bearer collected and the treasurer recorded.
 * A ledger line: written once, never changed. Online payments will be
 * recorded the same way.
 *
 * @property string $id
 * @property string $member_id
 * @property MembershipCategory $category
 * @property int $amount_cents
 * @property PaymentChannel $channel
 * @property CarbonImmutable $received_on
 * @property ?string $reference
 * @property ?string $note
 * @property ?int $recorded_by
 */
class MembershipPayment extends Model
{
    use HasUlids;

    protected $table = 'membership_payments';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'category' => MembershipCategory::class,
            'channel' => PaymentChannel::class,
            'amount_cents' => 'integer',
            'received_on' => 'immutable_date',
        ];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Membership payments are a ledger: they are never changed.'));
    }

    public static function recordFor(Member $member, Money $amount, PaymentChannel $channel, \DateTimeInterface $receivedOn, ?string $reference, ?string $note, User $recordedBy): self
    {
        if (! $amount->isPositive()) {
            throw MembershipException::amountMustBePositive();
        }
        if ($receivedOn->format('Y-m-d') > now()->format('Y-m-d')) {
            throw MembershipException::receivedInFuture();
        }

        $blank = fn (?string $v) => $v === null || trim($v) === '' ? null : trim($v);

        return new self([
            'member_id' => $member->id,
            'category' => $member->category,
            'amount_cents' => $amount->cents,
            'channel' => $channel,
            'received_on' => $receivedOn->format('Y-m-d'),
            'reference' => $blank($reference),
            'note' => $blank($note),
            'recorded_by' => $recordedBy->id,
        ]);
    }

    public function amount(): Money
    {
        return Money::fromCents($this->amount_cents);
    }

    /** @return BelongsTo<Member, $this> */
    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class);
    }

    /** @return BelongsTo<User, $this> */
    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }
}
