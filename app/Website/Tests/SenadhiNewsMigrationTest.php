<?php

declare(strict_types=1);

namespace App\Website\Tests;

use App\Foundation\Testing\TestCase;
use App\Website\Entities\Models\ContentEntry;
use App\Website\UseCases\SiteContent;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\Test;

final class SenadhiNewsMigrationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->artisan('content:import');
        $this->migration = require database_path('migrations/2026_11_26_120000_add_senadhi_2026_news_posts.php');
    }

    private function newsTitles(): array
    {
        SiteContent::flush();

        return array_column(SiteContent::get('news')['items'], 'title');
    }

    #[Test]
    public function when_the_site_already_has_news_then_the_senadhi_posts_are_added_after_the_event(): void
    {
        $this->migration->down();
        $this->assertCount(3, $this->newsTitles());

        $this->migration->up();

        $titles = $this->newsTitles();
        $this->assertCount(7, $titles);
        $this->assertStringContainsString('කණ්ඩායම් ලියාපදිංචිය', $titles[1]);
        $this->assertSame('සේනාදි අභියෝගතා කුසලානය රථ පෙළපාලියකින් එළිදැක්වේ', $titles[3]);
        $this->assertSame("Prime Minister's visit", $titles[5]);
    }

    #[Test]
    public function when_the_migration_runs_twice_then_the_posts_are_added_once(): void
    {
        $this->migration->up();

        $this->assertCount(7, $this->newsTitles());
    }

    #[Test]
    public function when_editors_changed_the_event_then_it_is_left_alone(): void
    {
        $this->migration->down();
        $event = ContentEntry::query()->where('type', 'news')->orderBy('position')->first();
        $event->update(['data' => ['body' => ['Edited by the committee.']] + $event->data]);

        $this->migration->up();

        $this->assertSame(['Edited by the committee.'], $event->fresh()->data['body']);
    }

    #[Test]
    public function when_a_post_has_extra_photos_then_they_show(): void
    {
        $parade = collect(SiteContent::get('news')['items'])->firstWhere('title', 'සේනාදි අභියෝගතා කුසලානය රථ පෙළපාලියකින් එළිදැක්වේ');

        $this->get("/news/{$parade['slug']}")->assertInertia(fn (Assert $page) => $page
            ->component('public/news/show')
            ->has('item.gallery', 4)
            ->where('item.gallery.0.image', '/images/news/senadhi-trophy-parade-2.jpg'));
    }
}
