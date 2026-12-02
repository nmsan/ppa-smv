<?php

declare(strict_types=1);

namespace App\Membership\UseCases\Requests;

use App\Membership\Entities\PaymentChannel;
use Illuminate\Validation\Rule;
use Spatie\LaravelData\Attributes\MapInputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

#[MapInputName(SnakeCaseMapper::class)]
final class RecordMembershipPaymentRequest extends Data
{
    public function __construct(
        /** In rupees, as typed. */
        public float $amount,
        public PaymentChannel $channel,
        public string $receivedOn,
        public ?string $reference = null,
        public ?string $note = null,
    ) {}

    public static function rules(): array
    {
        return [
            'amount' => ['required', 'numeric', 'min:1', 'max:10000000'],
            'channel' => ['required', Rule::enum(PaymentChannel::class)],
            'received_on' => ['required', 'date', 'before_or_equal:today'],
            'reference' => ['nullable', 'string', 'max:120'],
            'note' => ['nullable', 'string', 'max:255'],
        ];
    }

    public static function attributes(): array
    {
        return ['amount' => 'amount (LKR)', 'received_on' => 'date received'];
    }

    public function amountCents(): int
    {
        return (int) round($this->amount * 100);
    }
}
