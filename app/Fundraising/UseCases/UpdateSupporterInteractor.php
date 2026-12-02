<?php

declare(strict_types=1);

namespace App\Fundraising\UseCases;

use App\Fundraising\Entities\Models\Supporter;
use App\Fundraising\UseCases\Concerns\RequiresTreasurer;
use App\Fundraising\UseCases\Exceptions\FundraisingException;
use App\Fundraising\UseCases\Requests\SupporterDetailsRequest;
use App\IAM\Entities\Models\User;

/** Corrects a supporter's details. Making them a business unlinks their membership. */
final readonly class UpdateSupporterInteractor
{
    use RequiresTreasurer;

    public function execute(User $user, string $supporterId, SupporterDetailsRequest $request): Supporter
    {
        $this->authorise($user);
        $supporter = Supporter::query()->find($supporterId) ?? throw FundraisingException::supporterNotFound();

        $name = (string) $request->name;
        if (Supporter::query()->named($name)->whereKeyNot($supporter->id)->exists()) {
            throw FundraisingException::nameTakenByAnother($name);
        }

        $supporter->changeDetails($name, $request->kind, $request->details());
        $supporter->save();

        return $supporter;
    }
}
