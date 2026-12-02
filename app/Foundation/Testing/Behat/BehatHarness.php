<?php

declare(strict_types=1);

namespace App\Foundation\Testing\Behat;

use App\Foundation\Testing\TestCase;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Foundation\Application;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use PHPUnit\TextUI\Configuration\Builder;
use RuntimeException;

/**
 * Lets Behat drive the app the same way the module tests do: a fresh app on a
 * fresh in-memory database for every scenario, with Laravel's HTTP test helpers.
 */
final class BehatHarness extends TestCase
{
    /** Same settings as phpunit.xml, applied before the app reads its .env file. */
    private const ENV = [
        'APP_ENV' => 'testing',
        'APP_MAINTENANCE_DRIVER' => 'file',
        'BCRYPT_ROUNDS' => '4',
        'CACHE_STORE' => 'array',
        'DB_CONNECTION' => 'sqlite',
        'DB_DATABASE' => ':memory:',
        'MAIL_MAILER' => 'array',
        'QUEUE_CONNECTION' => 'sync',
        'SESSION_DRIVER' => 'array',
    ];

    public static function forScenario(): self
    {
        foreach (self::ENV as $name => $value) {
            putenv("{$name}={$value}");
            $_ENV[$name] = $value;
            $_SERVER[$name] = $value;
        }

        self::preparePhpUnit();

        $harness = new self('behat');
        $harness->setUp();

        // Uploads and imports go to throwaway disks, never the real storage folder.
        Storage::fake('local');
        Storage::fake('public');

        return $harness;
    }

    /**
     * Laravel's test teardown asks PHPUnit for its settings, which only exist when
     * PHPUnit is the runner. Give it the defaults once.
     */
    private static function preparePhpUnit(): void
    {
        static $prepared = false;

        if (! $prepared) {
            (new Builder)->build(['behat', '--no-configuration']);
            $prepared = true;
        }
    }

    public function createApplication(): Application
    {
        $app = parent::createApplication();

        // Never let a scenario touch a real database: RefreshDatabase wipes whatever it is given.
        $connection = $app['config']->get('database.default');
        $database = $app['config']->get("database.connections.{$connection}.database");

        if ($connection !== 'sqlite' || $database !== ':memory:') {
            throw new RuntimeException("Behat must run on an in-memory SQLite database, got {$connection}:{$database}.");
        }

        return $app;
    }

    public function app(): Application
    {
        return $this->app;
    }

    public function signIn(?Authenticatable $user): void
    {
        if ($user === null) {
            $this->app['auth']->guard()->logout();

            return;
        }

        $this->actingAs($user);
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  array<string, string>  $headers
     */
    public function send(string $method, string $uri, array $data, array $headers): TestResponse
    {
        return $this->call($method, $uri, $data, [], [], $this->transformHeadersToServerVars($headers));
    }

    public function finish(): void
    {
        $this->tearDown();
    }
}
