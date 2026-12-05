<?php

declare(strict_types=1);

/*
 * Only the testing paths are set here; everything else keeps Inertia's
 * defaults. The package looks for pages in js/Pages, but ours live in
 * js/pages: macOS ignores the case, the Linux CI runner does not, so every
 * test asserting a page name failed there.
 */
return [
    'testing' => [
        'ensure_pages_exist' => true,
        'page_paths' => [resource_path('js/pages')],
        'page_extensions' => ['js', 'jsx', 'svelte', 'ts', 'tsx', 'vue'],
    ],
];
