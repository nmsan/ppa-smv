<?php

declare(strict_types=1);

namespace App\Website\Tests;

use App\Foundation\Testing\TestCase;
use App\Website\Entities\ContentTypes;
use App\Website\UseCases\SiteContent;
use Inertia\Testing\AssertableInertia as Assert;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

final class PublicPagesTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->artisan('content:import');
        $this->artisan('supporters:import-lists');
    }

    /** @return array<string, list<mixed>> */
    public static function when_a_visitor_opens_a_public_page_then_it_renders_cases(): array
    {
        return [
            'home' => ['/', 'public/home', 'home'],
            'history' => ['/college/history', 'public/college/history', 'history'],
            'principals' => ['/college/principals', 'public/college/principals', 'content'],
            'goals' => ['/association/goals', 'public/association/goals', 'goals'],
            'office bearers' => ['/association/office-bearers', 'public/association/office-bearers', 'content'],
            'membership' => ['/membership', 'public/membership', 'membership'],
            'projects' => ['/projects', 'public/projects/index', 'projects'],
            'sponsors' => ['/projects/sponsors', 'public/projects/sponsors', 'sponsors'],
            'donors' => ['/projects/donors', 'public/projects/donors', 'donors'],
            'news' => ['/news', 'public/news/index', 'items'],
            'contact' => ['/contact', 'public/contact', 'bank'],
        ];
    }

    #[Test]
    #[DataProvider('when_a_visitor_opens_a_public_page_then_it_renders_cases')]
    public function when_a_visitor_opens_a_public_page_then_it_renders(string $url, string $component, string $prop): void
    {
        $this->get($url)
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component($component)
                ->has($prop)
                ->where('site.email', 'sncppa@gmail.com'));
    }

    #[Test]
    public function when_office_bearers_open_then_the_2026_2027_committee_shows(): void
    {
        $this->get('/association/office-bearers')->assertInertia(fn (Assert $page) => $page
            ->where('content.terms.0.term', '2026/2027')
            ->where('content.terms.0.officers.1.people.0.name', 'Mr. Duminda Thilakarathne')
            ->has('content.terms.0.committee', 19));
    }

    #[Test]
    public function when_principals_open_then_all_29_and_the_army_period_show(): void
    {
        $this->get('/college/principals')->assertInertia(fn (Assert $page) => $page->has('content.principals', 30));
    }

    #[Test]
    public function when_a_content_key_could_escape_the_folder_then_it_is_refused(): void
    {
        $this->expectException(InvalidArgumentException::class);
        SiteContent::get('../.env');
    }

    #[Test]
    public function when_goals_open_then_all_11_show_with_their_text(): void
    {
        $this->get('/association/goals')->assertInertia(fn (Assert $page) => $page
            ->has('goals.items', 11)
            ->where('goals.items.0.marker', 'අ')
            ->where('goals.items', fn ($items) => collect($items)->every(fn ($i) => mb_strlen($i['text']) > 20)));
    }

    #[Test]
    public function when_the_content_is_imported_then_no_text_is_empty(): void
    {
        $empty = [];
        foreach (glob(resource_path('content/*.json')) as $file) {
            $content = json_decode(file_get_contents($file), true);
            array_walk_recursive(
                $content,
                function ($value, $key) use (&$empty, $file) {
                    if (is_string($value) && trim($value) === '') {
                        $empty[] = basename($file).": {$key}";
                    }
                },
            );
        }

        $this->assertSame([], $empty);
    }

    /** @return array<string, list<mixed>> */
    public static function when_a_public_page_opens_then_it_says_where_it_is_edited_cases(): array
    {
        return [
            'home' => ['/', 'public/home', 'home'],
            'history' => ['/college/history', 'public/college/history', 'history'],
            'principals' => ['/college/principals', 'public/college/principals', 'content'],
            'goals' => ['/association/goals', 'public/association/goals', 'goals'],
            'office bearers' => ['/association/office-bearers', 'public/association/office-bearers', 'content'],
            'membership' => ['/membership', 'public/membership', 'membership'],
            'projects' => ['/projects', 'public/projects/index', 'projects'],
            'sponsors' => ['/projects/sponsors', 'public/projects/sponsors', 'sponsors'],
            'donors' => ['/projects/donors', 'public/projects/donors', 'donors'],
            'news' => ['/news', 'public/news/index', 'items'],
            'contact' => ['/contact', 'public/contact', 'bank'],
        ];
    }

    #[Test]
    #[DataProvider('when_a_public_page_opens_then_it_says_where_it_is_edited_cases')]
    public function when_a_public_page_opens_then_it_says_where_it_is_edited(string $url, string $component, string $prop): void
    {
        $this->get($url)->assertInertia(function (Assert $page) {
            $props = $page->toArray()['props'];
            $this->assertTrue(isset($props['editLink']['href']) || ContentTypes::exists($props['editContent'] ?? ''));
        });
    }

    #[Test]
    public function when_a_project_is_opened_then_it_has_its_own_page(): void
    {
        $project = SiteContent::get('projects')['items'][1];

        $this->get("/projects/{$project['slug']}")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('public/projects/show')
                ->where('project.slug', $project['slug'])
                ->where('project.title', $project['title'])
                ->has('others', 2)
                ->has('bank')
                ->where('editLink.href', "/admin/content/projects/{$project['slug']}/edit"));
    }

    #[Test]
    public function when_the_project_is_unknown_then_it_is_not_found(): void
    {
        $this->get('/projects/01JZZZZZZZZZZZZZZZZZZZZZZZ')->assertNotFound();
    }

    #[Test]
    public function when_a_news_post_is_opened_then_it_has_its_own_page(): void
    {
        $item = SiteContent::get('news')['items'][1];

        $this->get("/news/{$item['slug']}")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('public/news/show')
                ->where('item.slug', $item['slug'])
                ->where('item.title', $item['title'])
                ->where('item.body', $item['body'])
                ->where('others', fn ($others) => collect($others)->doesntContain('slug', $item['slug']))
                ->where('editLink.href', "/admin/content/news/{$item['slug']}/edit"));
    }

    #[Test]
    public function when_the_news_post_is_unknown_then_it_is_not_found(): void
    {
        $this->get('/news/01JZZZZZZZZZZZZZZZZZZZZZZZ')->assertNotFound();
    }

    #[Test]
    public function when_the_home_page_opens_then_it_shows_the_hero_and_live_figures(): void
    {
        $this->get('/')->assertInertia(fn (Assert $page) => $page
            ->where('home.hero.headline', '80 Years of Pride.')
            ->has('giving.raised_cents')
            ->has('giving.supporters')
            ->has('giving.shown')
            ->where('giving.raised_cents', fn ($cents) => $cents > 0)
            ->has('batches'));
    }
}
