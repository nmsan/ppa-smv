<?php

declare(strict_types=1);

namespace App\Website\IO\Http\Controllers;

use App\Foundation\IO\Http\Controllers\Controller;
use App\Fundraising\Entities\ContributionType;
use App\Fundraising\UseCases\GetPublicBoardInteractor;
use App\Membership\UseCases\ListMembershipPlansInteractor;
use App\Website\UseCases\GetHomePageInteractor;
use App\Website\UseCases\GetNewsPostInteractor;
use App\Website\UseCases\GetProjectPageInteractor;
use App\Website\UseCases\SiteContent;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Public website pages. Plain pages read the site content; pages with rules
 * (home, a project, a news post) call an interactor. "editContent" names the content type behind each page, so editors get an
 * "Edit this page" button.
 */
class PageController extends Controller
{
    public function home(GetHomePageInteractor $home): Response
    {
        return Inertia::render('public/home', ['editContent' => 'home', ...$home->execute()]);
    }

    public function history(): Response
    {
        return Inertia::render('public/college/history', ['editContent' => 'history', 'history' => SiteContent::get('history')]);
    }

    public function principals(): Response
    {
        return Inertia::render('public/college/principals', ['editContent' => 'principals', 'content' => SiteContent::get('principals')]);
    }

    public function goals(): Response
    {
        return Inertia::render('public/association/goals', ['editContent' => 'goals', 'goals' => SiteContent::get('goals')]);
    }

    public function officeBearers(): Response
    {
        return Inertia::render('public/association/office-bearers', ['editContent' => 'office-bearers', 'content' => SiteContent::get('office-bearers')]);
    }

    public function membership(ListMembershipPlansInteractor $plans): Response
    {
        return Inertia::render('public/membership', ['editContent' => 'membership',
            'membership' => SiteContent::get('membership'),
            // Fees come from the treasurer's membership plans, not the page text.
            'plans' => $plans->execute(),
        ]);
    }

    public function projects(): Response
    {
        return Inertia::render('public/projects/index', ['editContent' => 'projects',
            'projects' => SiteContent::get('projects')['items'],
            'bank' => SiteContent::get('site')['bank'],
        ]);
    }

    public function project(string $project, GetProjectPageInteractor $page): Response
    {
        $props = $page->execute($project);

        return Inertia::render('public/projects/show', [
            'editLink' => ['href' => "/admin/content/projects/{$project}/edit", 'roles' => ['super-admin', 'content-editor'], 'label' => 'Edit this project'],
            ...$props,
        ])->withViewData(['meta' => $props['share']]);
    }

    public function sponsors(GetPublicBoardInteractor $board): Response
    {
        return Inertia::render('public/projects/sponsors', [
            // Sponsors are managed as accounts by the treasurer, not as page content.
            'editLink' => ['href' => '/admin/supporters', 'roles' => ['super-admin', 'treasurer'], 'label' => 'Manage supporters'],
            'sponsors' => $board->execute(ContributionType::Sponsorship),
            'bank' => SiteContent::get('site')['bank'],
        ]);
    }

    public function donors(GetPublicBoardInteractor $board): Response
    {
        return Inertia::render('public/projects/donors', [
            // Donors are supporter accounts managed by the treasurer, like sponsors.
            'editLink' => ['href' => '/admin/supporters', 'roles' => ['super-admin', 'treasurer'], 'label' => 'Manage supporters'],
            'donors' => $board->execute(ContributionType::Donation),
            'bank' => SiteContent::get('site')['bank'],
        ]);
    }

    public function news(): Response
    {
        return Inertia::render('public/news/index', ['editContent' => 'news', 'items' => SiteContent::get('news')['items']]);
    }

    public function newsItem(string $item, GetNewsPostInteractor $post): Response
    {
        $props = $post->execute($item);

        return Inertia::render('public/news/show', [
            'editLink' => ['href' => "/admin/content/news/{$item}/edit", 'roles' => ['super-admin', 'content-editor'], 'label' => 'Edit this post'],
            ...$props,
        ])->withViewData(['meta' => $props['share']]);
    }

    public function contact(): Response
    {
        return Inertia::render('public/contact', ['editContent' => 'site', 'bank' => SiteContent::get('site')['bank']]);
    }
}
