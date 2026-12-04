<?php

declare(strict_types=1);

namespace App\IAM\IO\Commands\Concerns;

use Illuminate\Validation\ValidationException;

/** How the account commands print what went wrong, and a password shown once. */
trait ReportsRefusals
{
    private function reportInvalid(ValidationException $e): int
    {
        foreach ($e->validator->errors()->all() as $message) {
            $this->error($message);
        }

        return self::FAILURE;
    }

    private function showOnce(string $label, string $password, string $whom): void
    {
        $this->newLine();
        $this->line("  {$label}: <options=bold>{$password}</>");
        $this->newLine();
        $this->warn("This is shown only once. Give it to {$whom} privately and ask them to change it in Settings → Password.");
    }
}
