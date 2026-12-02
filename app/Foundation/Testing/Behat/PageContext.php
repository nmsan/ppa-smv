<?php

declare(strict_types=1);

namespace App\Foundation\Testing\Behat;

use Behat\Behat\Context\Context;
use Behat\Gherkin\Node\PyStringNode;
use Behat\Gherkin\Node\TableNode;
use Carbon\Carbon;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Console\Kernel as ConsoleKernel;
use Illuminate\Foundation\Application;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia;
use PHPUnit\Framework\Assert;
use RuntimeException;

/**
 * Shared steps for every suite: the app, page visits and form posts the way the
 * browser makes them, and checks on the Inertia page that comes back (component,
 * props, form errors, flash message). Module contexts reach it through {@see ModuleContext}.
 *
 * Values can refer to remembered ones as {name}, e.g. "/admin/members/{member.kasun}".
 */
final class PageContext implements Context
{
    private ?BehatHarness $harness = null;

    /** The answer to the last request itself (a redirect, for a form post). */
    private ?TestResponse $response = null;

    /** The page the browser ends up on after following redirects. */
    private ?TestResponse $page = null;

    private string $currentUrl = '/';

    /** @var array<string, string> */
    private array $memory = [];

    /** @BeforeScenario */
    public function startApplication(): void
    {
        $this->harness = BehatHarness::forScenario();
        $this->response = null;
        $this->page = null;
        $this->currentUrl = '/';
        $this->memory = [];
    }

    /** @AfterScenario */
    public function stopApplication(): void
    {
        Carbon::setTestNow();
        $this->harness?->finish();
        $this->harness = null;
    }

    public function app(): Application
    {
        return $this->harness()->app();
    }

    public function signIn(?Authenticatable $user): void
    {
        $this->harness()->signIn($user);
    }

    public function remember(string $name, string $value): void
    {
        $this->memory[$name] = $value;
    }

    /** Replaces {name} with remembered values. */
    public function fill(string $text): string
    {
        return preg_replace_callback('/\{([A-Za-z][\w.@-]*)\}/', function (array $match): string {
            if (! array_key_exists($match[1], $this->memory)) {
                throw new RuntimeException("Nothing remembered as \"{$match[1]}\".");
            }

            return $this->memory[$match[1]];
        }, $text);
    }

    /**
     * One request from the browser, then any redirects it follows. Forms send
     * from the page last visited, so back() returns there.
     *
     * @param  array<string, mixed>  $data
     */
    public function send(string $method, string $uri, array $data = []): TestResponse
    {
        $uri = $this->fill($uri);
        $this->response = $this->harness()->send(strtoupper($method), $uri, $data, ['Referer' => url($this->currentUrl)]);
        $this->page = $this->response;

        for ($hops = 0; $this->page->isRedirect() && $hops < 5; $hops++) {
            $location = (string) $this->page->headers->get('Location');
            $this->page = $this->harness()->send('GET', $location, [], ['Referer' => url($this->currentUrl)]);
            $this->currentUrl = $location;
        }

        if (strtoupper($method) === 'GET' && $hops === 0) {
            $this->currentUrl = $uri;
        }

        return $this->page;
    }

    // ── Time ──────────────────────────────────────────────────────────────

    /**
     * @Given today is :moment
     * @Given it is :moment
     */
    public function todayIs(string $moment): void
    {
        Carbon::setTestNow(Carbon::parse($moment)->setTimezone(config('app.timezone')));
    }

    // ── Site ─────────────────────────────────────────────────────────────

    /**
     * The public pages need the site's own content (contact details, bank account...).
     *
     * @Given the website content is in place
     */
    public function theWebsiteContentIsInPlace(): void
    {
        $this->app()->make(ConsoleKernel::class)->call('content:import');
    }

    // ── Visits and forms ─────────────────────────────────────────────────

    /**
     * @Given I am signed out
     */
    public function iAmSignedOut(): void
    {
        $this->signIn(null);
    }

    /**
     * @Given I am on :uri
     *
     * @When I visit :uri
     * @When I open :uri
     */
    public function iVisit(string $uri): void
    {
        $this->send('GET', $uri);
    }

    /**
     * Form fields, one per row. "@image:name.jpg" attaches a fake image, "field[]"
     * rows build a list and "a.b" rows build nested fields.
     *
     * @When I send the form to :method :uri with:
     */
    public function iSendTheFormWith(string $method, string $uri, TableNode $fields): void
    {
        $data = [];
        foreach ($fields->getRowsHash() as $field => $value) {
            $value = $this->fill((string) $value);
            $value = str_starts_with($value, '@image:') ? UploadedFile::fake()->image(substr($value, 7)) : $value;

            if (str_ends_with($field, '[]')) {
                $list = Arr::get($data, substr($field, 0, -2), []);
                $list[] = $value;
                Arr::set($data, substr($field, 0, -2), $list);
            } else {
                Arr::set($data, $field, $value);
            }
        }

        $this->send($method, $uri, $data);
    }

    /** @When I send the form to :method :uri */
    public function iSendTheEmptyForm(string $method, string $uri): void
    {
        $this->send($method, $uri);
    }

    /** @When I upload this CSV as :field to :uri: */
    public function iUploadThisCsv(string $field, string $uri, PyStringNode $csv): void
    {
        $file = UploadedFile::fake()->createWithContent('upload.csv', $csv->getRaw()."\n");

        $this->send('POST', $uri, [$field => $file]);
    }

    /** @When I remember the page prop :path as :name */
    public function iRememberThePageProp(string $path, string $name): void
    {
        $value = data_get($this->props(), $path);
        Assert::assertNotNull($value, "Nothing at \"{$path}\" to remember.\n".$this->describePage());

        $this->remember($name, (string) $value);
    }

    // ── Checks on where we are ───────────────────────────────────────────

    /** @Then I should see the :component page */
    public function iShouldSeeThePage(string $component): void
    {
        Assert::assertSame($component, $this->inertia()['component'], $this->describePage());
    }

    /** @Then I should be on :uri */
    public function iShouldBeOn(string $uri): void
    {
        Assert::assertSame($this->fill($uri), parse_url(url($this->currentUrl), PHP_URL_PATH) ?: '/', $this->describePage());
    }

    /** @Then I should be refused */
    public function iShouldBeRefused(): void
    {
        $this->theStatusShouldBe(403);
    }

    /** @Then the page should not be found */
    public function thePageShouldNotBeFound(): void
    {
        $this->theStatusShouldBe(404);
    }

    /** @Then I should be asked to sign in */
    public function iShouldBeAskedToSignIn(): void
    {
        $this->iShouldBeOn('/login');
    }

    /** @Then the status should be :status */
    public function theStatusShouldBe(int $status): void
    {
        Assert::assertSame($status, $this->page()->getStatusCode(), $this->describePage());
    }

    // ── Checks on the page ───────────────────────────────────────────────

    /**
     * The expected value is read as JSON when it can be (2, 1.5, true, null, "text"),
     * otherwise as plain text.
     *
     * @Then the page prop :path should be :expected
     */
    public function thePagePropShouldBe(string $path, string $expected): void
    {
        $this->assertProp($path, $this->parse($this->fill($expected)));
    }

    /** @Then the page prop :path should be: */
    public function thePagePropShouldBeBlock(string $path, PyStringNode $expected): void
    {
        $this->assertProp($path, json_decode($this->fill($expected->getRaw()), true, flags: JSON_THROW_ON_ERROR));
    }

    /** @Then the page prop :path should contain :text */
    public function thePagePropShouldContain(string $path, string $text): void
    {
        Assert::assertStringContainsString($this->fill($text), (string) data_get($this->props(), $path), $this->describePage());
    }

    /** @Then the page prop :path should have :count item(s) */
    public function thePagePropShouldHaveItems(string $path, int $count): void
    {
        $value = data_get($this->props(), $path);
        Assert::assertIsArray($value, "\"{$path}\" is not a list.\n".$this->describePage());
        Assert::assertCount($count, $value, $this->describePage());
    }

    /** @Then the page should have prop :path */
    public function thePageShouldHaveProp(string $path): void
    {
        Assert::assertTrue(Arr::has($this->props(), $path), "\"{$path}\" is missing.\n".$this->describePage());
    }

    /** @Then the page should not have prop :path */
    public function thePageShouldNotHaveProp(string $path): void
    {
        Assert::assertFalse(Arr::has($this->props(), $path), "\"{$path}\" should not be there.\n".$this->describePage());
    }

    /** @Then each item in :path should have :field equal to :expected */
    public function eachItemShouldHave(string $path, string $field, string $expected): void
    {
        $items = data_get($this->props(), $path);
        Assert::assertIsArray($items, $this->describePage());
        Assert::assertNotEmpty($items, "\"{$path}\" is empty, so the check proves nothing.");

        foreach ($items as $index => $item) {
            $this->assertSameValue($this->parse($this->fill($expected)), data_get($item, $field), "{$path}.{$index}.{$field}");
        }
    }

    /** @Then I should see the message :text */
    public function iShouldSeeTheMessage(string $text): void
    {
        Assert::assertStringContainsString($this->fill($text), (string) data_get($this->props(), 'flash.success'), $this->describePage());
    }

    /** @Then the form should have an error for :field */
    public function theFormShouldHaveAnErrorFor(string $field): void
    {
        Assert::assertNotEmpty($this->formErrors()[$field] ?? null, "No error for \"{$field}\".\n".$this->describePage());
    }

    /** @Then the form should have an error for :field saying :text */
    public function theFormShouldHaveAnErrorSaying(string $field, string $text): void
    {
        $this->theFormShouldHaveAnErrorFor($field);
        Assert::assertStringContainsString($this->fill($text), (string) $this->formErrors()[$field], $this->describePage());
    }

    /** @Then the form should have no errors */
    public function theFormShouldHaveNoErrors(): void
    {
        Assert::assertSame([], $this->formErrors(), $this->describePage());
    }

    /** @Then the page should not mention :text */
    public function thePageShouldNotMention(string $text): void
    {
        Assert::assertStringNotContainsString($this->fill($text), json_encode($this->props(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }

    /** @Then print the page */
    public function printThePage(): void
    {
        echo $this->describePage();
    }

    // ── Checks on stored data (for effects the page doesn't show) ────────

    /** @Then the :table table should have :count row(s) */
    public function theTableShouldHaveRows(string $table, int $count): void
    {
        Assert::assertSame($count, $this->app()['db']->table($table)->count());
    }

    /** @Then the :table table should have a row with: */
    public function theTableShouldHaveARowWith(string $table, TableNode $columns): void
    {
        $where = array_map(fn ($value) => $this->parse($this->fill((string) $value)), $columns->getRowsHash());

        $query = $this->app()['db']->table($table);
        foreach ($where as $column => $value) {
            $value === null ? $query->whereNull($column) : $query->where($column, $value);
        }

        Assert::assertTrue($query->exists(), "No {$table} row with ".json_encode($where).'. Rows: '.json_encode($this->app()['db']->table($table)->limit(10)->get()));
    }

    // ── Helpers ──────────────────────────────────────────────────────────

    public function page(): TestResponse
    {
        return $this->page ?? throw new RuntimeException('No page has been visited yet.');
    }

    /** @return array<string, mixed> */
    public function props(): array
    {
        return $this->inertia()['props'];
    }

    public function describePage(): string
    {
        $page = $this->page();

        try {
            $body = json_encode($this->inertia(), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        } catch (\Throwable) {
            $body = mb_substr((string) $page->getContent(), 0, 2000);
        }

        return "\nHTTP {$page->getStatusCode()} at {$this->currentUrl}\n{$body}\n";
    }

    private function harness(): BehatHarness
    {
        return $this->harness ?? throw new RuntimeException('The app only exists while a scenario runs.');
    }

    /** @return array{component: string, props: array<string, mixed>, url: string} */
    private function inertia(): array
    {
        $status = $this->page()->getStatusCode();
        $error = $this->page()->exception ? "\n".get_class($this->page()->exception).': '.$this->page()->exception->getMessage() : '';
        Assert::assertSame(200, $status, "Expected a page.\nHTTP {$status} at {$this->currentUrl}{$error}");

        return AssertableInertia::fromTestResponse($this->page())->toArray();
    }

    /** @return array<string, string> */
    private function formErrors(): array
    {
        return (array) ($this->props()['errors'] ?? []);
    }

    private function assertProp(string $path, mixed $expected): void
    {
        Assert::assertTrue(Arr::has($this->props(), $path), "\"{$path}\" is missing.\n".$this->describePage());
        $this->assertSameValue($expected, data_get($this->props(), $path), $path);
    }

    private function assertSameValue(mixed $expected, mixed $actual, string $path): void
    {
        if (is_int($expected) || is_float($expected)) {
            Assert::assertTrue(is_int($actual) || is_float($actual), "\"{$path}\" should be the number {$expected}, got ".json_encode($actual)."\n".$this->describePage());
            Assert::assertEquals($expected, $actual, "\"{$path}\"\n".$this->describePage());

            return;
        }

        Assert::assertSame($expected, $actual, "\"{$path}\"\n".$this->describePage());
    }

    private function parse(string $value): mixed
    {
        try {
            return json_decode($value, true, flags: JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return $value;
        }
    }
}
