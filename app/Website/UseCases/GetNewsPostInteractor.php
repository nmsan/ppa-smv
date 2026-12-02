<?php

declare(strict_types=1);

namespace App\Website\UseCases;

use App\Website\Entities\ShareMeta;
use App\Website\UseCases\Exceptions\WebsiteException;

/** One news post or event, a few others, and how the page looks when shared. */
final readonly class GetNewsPostInteractor
{
    /** @return array{item: array<string, mixed>, others: list<array<string, mixed>>, share: array<string, mixed>} */
    public function execute(string $slug): array
    {
        $items = SiteContent::get('news')['items'];
        $current = collect($items)->firstWhere('slug', $slug) ?? throw WebsiteException::pageNotFound();

        // Posts without their own photo fall back to the first gallery photo, then the crest.
        $image = $current['image'] ?? ($current['gallery'][0]['image'] ?? null);

        return [
            'item' => $current,
            'others' => array_slice(array_values(array_filter($items, fn (array $n) => $n['slug'] !== $slug)), 0, 4),
            'share' => ShareMeta::make($current['title'], $current['body'] ?? [], $image, 'article', $current['type'] === 'event' ? null : ($current['date'] ?? null)),
        ];
    }
}
