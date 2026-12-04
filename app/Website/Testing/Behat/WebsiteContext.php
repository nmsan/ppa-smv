<?php

declare(strict_types=1);

namespace App\Website\Testing\Behat;

use App\Foundation\Testing\Behat\ModuleContext;
use App\Website\Entities\Models\ContentEntry;
use App\Website\UseCases\SiteContent;
use Behat\Gherkin\Node\TableNode;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Str;

/** The public website's content as it is when a scenario starts. */
final class WebsiteContext extends ModuleContext
{
    /**
     * The content the site went live with (resources/content). The public
     * pages need it: contact details, the bank account, the home page...
     *
     * @Given the website content is in place
     */
    public function theWebsiteContentIsInPlace(): void
    {
        Artisan::call('content:import');
        SiteContent::flush();
    }

    /**
     * Columns: title, type (news/notice/event), date. Added at the top of the
     * news list; each id is remembered as {news.<first word of the title>}.
     *
     * @Given the following news exist:
     */
    public function theFollowingNewsExist(TableNode $news): void
    {
        foreach ($news->getHash() as $row) {
            $position = (ContentEntry::query()->where('type', 'news')->min('position') ?? 0) - 1;
            $entry = ContentEntry::query()->create(['type' => 'news', 'position' => $position, 'data' => [
                'type' => $this->blankToNull($row['type'] ?? null) ?? 'news',
                'title' => $row['title'],
                'date' => $this->blankToNull($row['date'] ?? null),
                'body' => ['Written for this scenario.'],
            ]]);

            $this->pages->remember('news.'.Str::lower((string) strtok($row['title'], ' ')), $entry->id);
        }
        SiteContent::flush();
    }
}
