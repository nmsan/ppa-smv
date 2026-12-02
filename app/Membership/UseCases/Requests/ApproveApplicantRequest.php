<?php

declare(strict_types=1);

namespace App\Membership\UseCases\Requests;

use App\Membership\Entities\MembershipCategory;
use Spatie\LaravelData\Data;

final class ApproveApplicantRequest extends Data
{
    public function __construct(
        /** Approve on another plan than the one requested (for example annual instead of life). */
        public ?MembershipCategory $category = null,
    ) {}

    public static function rules(): array
    {
        return ['category' => ['nullable', 'in:annual,life']];
    }
}
