<?php

declare(strict_types=1);

namespace App\Events\UseCases\Contracts;

use App\Events\UseCases\Responses\TicketEmail;

/** Emails a buyer their tickets. Throws if the email could not be handed over for delivery. */
interface TicketMailer
{
    public function send(TicketEmail $email): void;
}
