<?php

declare(strict_types=1);

namespace App\Events\Testing;

use App\Events\UseCases\Contracts\EventNotifier;
use App\Events\UseCases\Responses\NoticeEmail;
use RuntimeException;

/** Keeps the notices instead of sending them; list addresses in $failingFor to act like a mailbox that refuses mail. */
final class FakeEventNotifier implements EventNotifier
{
    /** @var list<NoticeEmail> */
    public array $sent = [];

    /** @var list<string> */
    public array $failingFor = [];

    public function send(NoticeEmail $notice): void
    {
        if (in_array($notice->to, $this->failingFor, true)) {
            throw new RuntimeException('Mailbox unavailable');
        }

        $this->sent[] = $notice;
    }

    /** @return list<string> */
    public function recipients(): array
    {
        return array_map(fn (NoticeEmail $n) => $n->to, $this->sent);
    }
}
