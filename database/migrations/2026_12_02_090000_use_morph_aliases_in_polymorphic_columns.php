<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Polymorphic columns stored full class names. The models are moving into
 * feature modules, so they now store the aliases from AppServiceProvider::MORPH_MAP.
 * The class names are written out here, not taken from the classes, because
 * those classes are about to move.
 */
return new class extends Migration
{
    private const ALIASES = [
        'App\\Models\\User' => 'user',
        'App\\Infrastructure\\Persistence\\Eloquent\\Models\\MemberModel' => 'member',
        'App\\Infrastructure\\Persistence\\Eloquent\\Models\\SupporterModel' => 'supporter',
        'App\\Infrastructure\\Persistence\\Eloquent\\Models\\ContributionModel' => 'contribution',
        'App\\Infrastructure\\Persistence\\Eloquent\\Models\\FundraisingEventModel' => 'fundraising_event',
        'App\\Models\\ContentEntry' => 'content_entry',
    ];

    private const COLUMNS = [
        ['activity_log', 'subject_type'],
        ['activity_log', 'causer_type'],
        ['model_has_roles', 'model_type'],
        ['model_has_permissions', 'model_type'],
    ];

    public function up(): void
    {
        $this->rewrite(self::ALIASES);
    }

    public function down(): void
    {
        $this->rewrite(array_flip(self::ALIASES));
    }

    /** @param  array<string, string>  $map */
    private function rewrite(array $map): void
    {
        foreach (self::COLUMNS as [$table, $column]) {
            foreach ($map as $from => $to) {
                DB::table($table)->where($column, $from)->update([$column => $to]);
            }
        }
    }
};
