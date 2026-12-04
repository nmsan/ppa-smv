<?php

declare(strict_types=1);

namespace App\Events\Testing;

use App\Events\UseCases\Contracts\TicketMailer;
use App\Events\UseCases\Responses\TicketEmail;
use RuntimeException;

/** Keeps the emails instead of sending them; set $failing to act like a mail server that is down. */
final class FakeTicketMailer implements TicketMailer
{
    /** @var list<TicketEmail> */
    public array $sent = [];

    public bool $failing = false;

    public function send(TicketEmail $email): void
    {
        if ($this->failing) {
            throw new RuntimeException('The mail server is down.');
        }

        $this->sent[] = $email;
    }
}
