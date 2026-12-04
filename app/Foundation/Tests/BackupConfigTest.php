<?php

declare(strict_types=1);

namespace App\Foundation\Tests;

use App\Foundation\Testing\TestCase;
use PHPUnit\Framework\Attributes\Test;

/**
 * .env.example leaves BACKUP_NOTIFY_EMAIL blank. A blank address used to reach
 * spatie/laravel-backup, which refuses it while booting, so every artisan
 * command failed on a fresh copy (and in CI).
 */
final class BackupConfigTest extends TestCase
{
    /** @return array<string, mixed> config/backup.php read with these variables set */
    private function backupConfigWith(array $env): array
    {
        $before = [];
        foreach ($env as $name => $value) {
            $before[$name] = getenv($name);
            putenv("{$name}={$value}");
            $_ENV[$name] = $_SERVER[$name] = $value;
        }

        try {
            return require config_path('backup.php');
        } finally {
            foreach ($before as $name => $value) {
                $value === false ? putenv($name) : putenv("{$name}={$value}");
                unset($_ENV[$name], $_SERVER[$name]);
            }
        }
    }

    #[Test]
    public function when_the_backup_email_is_blank_then_the_from_address_is_used(): void
    {
        $config = $this->backupConfigWith(['BACKUP_NOTIFY_EMAIL' => '', 'MAIL_FROM_ADDRESS' => 'office@ppa.test']);

        $this->assertSame('office@ppa.test', $config['notifications']['mail']['to']);
    }

    #[Test]
    public function when_both_addresses_are_blank_then_a_placeholder_keeps_the_app_booting(): void
    {
        $config = $this->backupConfigWith(['BACKUP_NOTIFY_EMAIL' => '', 'MAIL_FROM_ADDRESS' => '']);

        $this->assertSame('hello@example.com', $config['notifications']['mail']['to']);
    }

    #[Test]
    public function when_the_backup_email_is_set_then_it_is_used(): void
    {
        $config = $this->backupConfigWith(['BACKUP_NOTIFY_EMAIL' => 'treasurer@ppa.test', 'MAIL_FROM_ADDRESS' => 'office@ppa.test']);

        $this->assertSame('treasurer@ppa.test', $config['notifications']['mail']['to']);
    }
}
