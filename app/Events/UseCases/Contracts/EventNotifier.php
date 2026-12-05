<?php

declare(strict_types=1);

namespace App\Events\UseCases\Contracts;

use App\Events\UseCases\Responses\NoticeEmail;

/** Tells one person something about an event. Throws if it could not be handed over for delivery. */
interface EventNotifier
{
    public function send(NoticeEmail $notice): void;
}
