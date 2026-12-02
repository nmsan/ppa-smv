<?php

declare(strict_types=1);

namespace App\Foundation\IO\Providers;

use App\Infrastructure\Persistence\Eloquent\Models\ContributionModel;
use App\Infrastructure\Persistence\Eloquent\Models\FundraisingEventModel;
use App\Infrastructure\Persistence\Eloquent\Models\MemberModel;
use App\Infrastructure\Persistence\Eloquent\Models\SupporterModel;
use App\Models\ContentEntry;
use App\Models\User;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Stable names stored in polymorphic columns (activity_log.subject_type and
     * causer_type, model_has_roles.model_type) instead of class names, so models
     * can move between modules without breaking stored rows. Keep in step with
     * the 2026_12_02 migration that rewrote the old class names.
     */
    public const MORPH_MAP = [
        'user' => User::class,
        'member' => MemberModel::class,
        'supporter' => SupporterModel::class,
        'contribution' => ContributionModel::class,
        'fundraising_event' => FundraisingEventModel::class,
        'content_entry' => ContentEntry::class,
    ];

    public function boot(): void
    {
        Relation::enforceMorphMap(self::MORPH_MAP);
    }
}
