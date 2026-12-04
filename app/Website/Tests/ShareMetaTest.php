<?php

declare(strict_types=1);

namespace App\Website\Tests;

use App\Foundation\Testing\TestCase;
use App\Website\UseCases\SiteContent;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\Test;

final class ShareMetaTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->artisan('content:import');
        $this->artisan('supporters:import-lists');
    }

    #[Test]
    public function when_a_news_post_is_shared_then_it_has_link_preview_tags(): void
    {
        $post = SiteContent::get('news')['items'][0];

        $html = $this->get("/news/{$post['slug']}")->assertOk()->getContent();

        $this->assertStringContainsString('<meta property="og:title" content="'.e($post['title']).'">', $html);
        $this->assertStringContainsString('<meta property="og:url" content="'.url("/news/{$post['slug']}").'">', $html);
        $this->assertStringContainsString('<meta property="og:image" content="'.url($post['image']).'">', $html);
        $this->assertStringContainsString('<meta name="twitter:card" content="summary_large_image">', $html);
        $this->assertStringContainsString('<meta property="og:type" content="article">', $html);
    }

    #[Test]
    public function when_a_project_is_shared_then_the_tags_reach_the_share_buttons(): void
    {
        $project = SiteContent::get('projects')['items'][0];
        $url = url("/projects/{$project['slug']}");

        $response = $this->get("/projects/{$project['slug']}")->assertOk();

        $this->assertStringContainsString('<meta property="og:title" content="'.e($project['title']).'">', $response->getContent());
        $this->assertStringContainsString('<meta property="og:image" content="'.url($project['image']).'">', $response->getContent());

        $response->assertInertia(fn (Assert $page) => $page
            ->where('share.url', $url)
            ->where('share.title', $project['title'])
            ->where('share.description', fn ($d) => $d !== '' && mb_strlen($d) <= 203));
    }

    #[Test]
    public function when_another_page_is_shared_then_the_site_name_and_crest_are_used(): void
    {
        $this->assertStringContainsString('<meta property="og:title" content="'.e(config('app.name')).'">', $this->get('/contact')->getContent());
        $this->assertStringContainsString('<meta property="og:image" content="'.url('/images/brand/logo.png').'">', $this->get('/contact')->getContent());
    }
}
