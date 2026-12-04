<?php

declare(strict_types=1);

namespace App\Foundation\Testing\Behat;

use Behat\Behat\Context\Context;
use Behat\Behat\Hook\Scope\BeforeScenarioScope;

/**
 * Base for a module's own steps: gives them the shared {@see PageContext}.
 */
abstract class ModuleContext implements Context
{
    protected PageContext $pages;

    /** @BeforeScenario */
    public function gatherPageContext(BeforeScenarioScope $scope): void
    {
        $this->pages = $scope->getEnvironment()->getContext(PageContext::class);
    }

    /** Empty table cells mean "not given". */
    protected function blankToNull(?string $value): ?string
    {
        return $value === null || trim($value) === '' ? null : trim($value);
    }

    /** @return list<string> */
    protected function listOf(?string $value): array
    {
        return array_values(array_filter(array_map('trim', explode(',', (string) $value)), fn (string $item) => $item !== ''));
    }
}
