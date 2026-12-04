<?php

declare(strict_types=1);

namespace App\Foundation\Tests;

use App\Foundation\Testing\TestCase;
use App\IAM\Entities\Models\User;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;

final class MorphAliasesTest extends TestCase
{
    private function migration(): object
    {
        return require base_path('database/migrations/2026_12_02_090000_use_morph_aliases_in_polymorphic_columns.php');
    }

    #[Test]
    public function when_a_role_is_given_then_the_alias_is_stored_not_the_class_name(): void
    {
        $user = User::factory()->create();
        $user->assignRole('super-admin');

        $this->assertSame('user', DB::table('model_has_roles')->value('model_type'));
    }

    #[Test]
    public function when_rows_hold_old_class_names_then_the_migration_turns_them_into_aliases(): void
    {
        $user = User::factory()->create();
        $roleId = DB::table('roles')->where('name', 'treasurer')->value('id');
        DB::table('model_has_roles')->insert(['role_id' => $roleId, 'model_type' => 'App\\Models\\User', 'model_id' => $user->id]);
        DB::table('activity_log')->insert([
            'log_name' => 'content', 'description' => 'updated',
            'subject_type' => 'App\\Models\\ContentEntry', 'subject_id' => 'x',
            'causer_type' => 'App\\Models\\User', 'causer_id' => $user->id,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->migration()->up();

        $this->assertTrue($user->fresh()->hasRole('treasurer'));
        $this->assertSame(['content_entry', 'user'], [
            DB::table('activity_log')->value('subject_type'),
            DB::table('activity_log')->value('causer_type'),
        ]);
    }

    #[Test]
    public function when_rows_belong_to_a_model_that_no_longer_exists_then_the_migration_leaves_them(): void
    {
        DB::table('activity_log')->insert([
            'log_name' => 'sponsors', 'description' => 'created',
            'subject_type' => 'App\\Infrastructure\\Persistence\\Eloquent\\Models\\SponsorModel', 'subject_id' => 'x',
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->migration()->up();

        $this->assertSame('App\\Infrastructure\\Persistence\\Eloquent\\Models\\SponsorModel', DB::table('activity_log')->value('subject_type'));
    }
}
