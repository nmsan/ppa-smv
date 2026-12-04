<?php

declare(strict_types=1);

namespace App\Membership\Testing;

use App\Membership\UseCases\Contracts\Notifier;

/** Remembers what would have been sent. */
final class SpyNotifier implements Notifier
{
    /** @var list<array{member: string, template: string, data: array<string, scalar|null>}> */
    public array $sent = [];

    public function notifyMember(string $memberId, string $template, array $data = []): void
    {
        $this->sent[] = ['member' => $memberId, 'template' => $template, 'data' => $data];
    }

    /** @return list<string> */
    public function templates(): array
    {
        return array_column($this->sent, 'template');
    }
}
