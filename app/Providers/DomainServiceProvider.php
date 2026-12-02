<?php

namespace App\Providers;

use App\Application\Ports\ActorResolver;
use App\Application\Ports\Clock;
use App\Application\Ports\DashboardQueries;
use App\Infrastructure\Access\EloquentActorResolver;
use App\Infrastructure\Queries\EloquentDashboardQueries;
use App\Infrastructure\System\SystemClock;
use Illuminate\Support\ServiceProvider;

/** The one place where ports (interfaces) are connected to adapters (implementations). */
class DomainServiceProvider extends ServiceProvider
{
    /** @var array<class-string, class-string> */
    public array $bindings = [
        Clock::class => SystemClock::class,
        ActorResolver::class => EloquentActorResolver::class,
        DashboardQueries::class => EloquentDashboardQueries::class,
    ];
}
