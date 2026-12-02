<?php

declare(strict_types=1);

namespace App\Foundation\IO\Providers;

use App\Foundation\IO\Storage\PublicDiskImageStore;
use App\Foundation\UseCases\Contracts\ImageStore;
use App\IAM\Entities\Models\User;
use App\Infrastructure\Persistence\Eloquent\Models\ContributionModel;
use App\Infrastructure\Persistence\Eloquent\Models\FundraisingEventModel;
use App\Infrastructure\Persistence\Eloquent\Models\SupporterModel;
use App\Membership\Entities\Models\Member;
use App\Membership\IO\Notifications\LogNotifier;
use App\Membership\UseCases\Contracts\Notifier;
use App\Models\ContentEntry;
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
        'member' => Member::class,
        'supporter' => SupporterModel::class,
        'contribution' => ContributionModel::class,
        'fundraising_event' => FundraisingEventModel::class,
        'content_entry' => ContentEntry::class,
    ];

    /** Use-case contracts and the adapters that implement them. */
    public $singletons = [
        ImageStore::class => PublicDiskImageStore::class,
        Notifier::class => LogNotifier::class,
    ];

    public function boot(): void
    {
        Relation::enforceMorphMap(self::MORPH_MAP);
    }
}
