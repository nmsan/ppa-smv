<?php

declare(strict_types=1);

namespace App\Website\UseCases;

use App\Website\Entities\ShareMeta;
use App\Website\UseCases\Exceptions\WebsiteException;

/** One school project, the others to browse, and how the page looks when shared. */
final readonly class GetProjectPageInteractor
{
    /** @return array{project: array<string, mixed>, others: list<array<string, mixed>>, bank: mixed, share: array<string, mixed>} */
    public function execute(string $slug): array
    {
        $projects = SiteContent::get('projects')['items'];
        $current = collect($projects)->firstWhere('slug', $slug) ?? throw WebsiteException::pageNotFound();

        return [
            'project' => $current,
            'others' => array_values(array_filter($projects, fn (array $p) => $p['slug'] !== $slug)),
            'bank' => SiteContent::get('site')['bank'],
            'share' => ShareMeta::make($current['title'], [
                $current['summary'] ?? null,
                ...($current['body'] ?? []),
                "A school project by the Senanayake Central College Past Pupils' Association, Madampe. Support it through the association's official bank account.",
            ], $current['image'] ?? null),
        ];
    }
}
