<?php

declare(strict_types=1);

namespace App\Membership\UseCases\Contracts;

/** Tells a member something (approved, fee received) by email or SMS. */
interface Notifier
{
    /** @param  array<string, scalar|null>  $data */
    public function notifyMember(string $memberId, string $template, array $data = []): void;
}
