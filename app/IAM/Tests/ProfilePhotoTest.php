<?php

declare(strict_types=1);

namespace App\IAM\Tests;

use App\Foundation\Testing\TestCase;
use App\IAM\Entities\Models\User;
use App\IAM\Entities\Role;
use App\Infrastructure\Persistence\Eloquent\Models\MemberModel;
use App\Infrastructure\Persistence\Eloquent\Models\SupporterModel;
use Database\Seeders\RoleSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia;
use PHPUnit\Framework\Attributes\Test;

final class ProfilePhotoTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
    }

    #[Test]
    public function when_a_photo_is_uploaded_then_its_url_is_shared_with_the_page(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->post('/settings/profile/avatar', ['avatar' => UploadedFile::fake()->image('me.jpg', 300, 300)])
            ->assertSessionHasNoErrors()
            ->assertRedirect('/settings/profile');

        $user->refresh();
        $this->assertStringStartsWith('avatars/', $user->avatar_path);
        Storage::disk('public')->assertExists($user->avatar_path);

        $this->actingAs($user)->get('/settings/profile')
            ->assertInertia(fn (AssertableInertia $p) => $p->where('auth.user.avatar', Storage::disk('public')->url($user->avatar_path))
                ->missing('auth.user.avatar_path'));
    }

    #[Test]
    public function when_a_new_photo_is_uploaded_then_the_old_file_is_removed(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->post('/settings/profile/avatar', ['avatar' => UploadedFile::fake()->image('a.png', 200, 200)]);
        $first = $user->refresh()->avatar_path;

        $this->actingAs($user)->post('/settings/profile/avatar', ['avatar' => UploadedFile::fake()->image('b.png', 200, 200)]);

        Storage::disk('public')->assertMissing($first);
        Storage::disk('public')->assertExists($user->refresh()->avatar_path);
    }

    #[Test]
    public function when_the_file_is_not_an_image_or_too_large_then_it_is_refused(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->post('/settings/profile/avatar', ['avatar' => UploadedFile::fake()->create('cv.pdf', 100, 'application/pdf')])
            ->assertSessionHasErrors('avatar');

        $this->actingAs($user)
            ->post('/settings/profile/avatar', ['avatar' => UploadedFile::fake()->image('big.jpg', 300, 300)->size(3000)])
            ->assertSessionHasErrors('avatar');

        $this->assertNull($user->refresh()->avatar_path);
    }

    #[Test]
    public function when_the_photo_is_removed_then_the_file_goes_too(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->post('/settings/profile/avatar', ['avatar' => UploadedFile::fake()->image('me.jpg', 200, 200)]);
        $path = $user->refresh()->avatar_path;

        $this->actingAs($user)->delete('/settings/profile/avatar')->assertRedirect('/settings/profile');

        $this->assertNull($user->refresh()->avatar_path);
        Storage::disk('public')->assertMissing($path);
    }

    #[Test]
    public function when_a_member_has_a_login_with_a_photo_then_the_member_list_shows_it(): void
    {
        $this->seed(RoleSeeder::class);
        $admin = User::factory()->create();
        $admin->assignRole(Role::MembershipSecretary->value);

        $withPhoto = User::factory()->create(['avatar_path' => 'avatars/kasun.jpg']);
        MemberModel::query()->create(['full_name' => 'Kasun Perera', 'membership_number' => 'M-1', 'category' => 'annual', 'status' => 'active', 'source' => 'register', 'applied_at' => now(), 'user_id' => $withPhoto->id]);
        MemberModel::query()->create(['full_name' => 'Nimal Silva', 'membership_number' => 'M-2', 'category' => 'annual', 'status' => 'active', 'source' => 'register', 'applied_at' => now()]);

        $this->actingAs($admin)->get('/admin/members')
            ->assertInertia(fn (AssertableInertia $p) => $p
                ->where('members.data.0.name', 'Kasun Perera')
                ->where('members.data.0.avatar', Storage::disk('public')->url('avatars/kasun.jpg'))
                ->where('members.data.1.avatar', null));
    }

    #[Test]
    public function when_a_supporter_is_a_member_with_a_photo_then_the_supporter_pages_show_it(): void
    {
        $this->seed(RoleSeeder::class);
        $treasurer = User::factory()->create();
        $treasurer->assignRole(Role::Treasurer->value);

        $account = User::factory()->create(['avatar_path' => 'avatars/kasun.jpg']);
        $member = MemberModel::query()->create(['full_name' => 'Kasun Perera', 'membership_number' => 'M-1', 'category' => 'annual', 'status' => 'active', 'source' => 'register', 'applied_at' => now(), 'user_id' => $account->id]);
        $linked = SupporterModel::query()->create(['name' => 'Kasun Perera', 'kind' => 'individual', 'member_id' => $member->id, 'show_publicly' => true]);
        SupporterModel::query()->create(['name' => 'Lanka Hardware', 'kind' => 'business', 'show_publicly' => true]);
        $url = Storage::disk('public')->url('avatars/kasun.jpg');

        $this->actingAs($treasurer)->get('/admin/supporters')
            ->assertInertia(fn (AssertableInertia $p) => $p
                ->where('supporters', fn ($rows) => collect($rows)->pluck('avatar', 'name')->all() === ['Kasun Perera' => $url, 'Lanka Hardware' => null]));

        $this->actingAs($treasurer)->get("/admin/supporters/{$linked->id}")
            ->assertInertia(fn (AssertableInertia $p) => $p->where('account.member.avatar', $url));
    }

    #[Test]
    public function when_a_supporter_is_a_member_with_a_photo_then_the_public_sponsor_and_donor_pages_show_it(): void
    {
        $this->seed(RoleSeeder::class);
        $this->artisan('content:import');

        $account = User::factory()->create(['avatar_path' => 'avatars/kasun.jpg']);
        $member = MemberModel::query()->create(['full_name' => 'Kasun Perera', 'membership_number' => 'M-1', 'category' => 'annual', 'status' => 'active', 'source' => 'register', 'applied_at' => now(), 'user_id' => $account->id]);
        $person = SupporterModel::query()->create(['name' => 'Kasun Perera', 'kind' => 'individual', 'member_id' => $member->id, 'show_publicly' => true]);
        $business = SupporterModel::query()->create(['name' => 'Lanka Hardware', 'kind' => 'business', 'show_publicly' => true]);
        foreach ([[$person, 'donation', 500000], [$person, 'sponsorship', 100000], [$business, 'sponsorship', 900000]] as [$s, $type, $cents]) {
            $s->contributions()->create(['type' => $type, 'amount_cents' => $cents, 'received_on' => '2026-03-01']);
        }
        $url = Storage::disk('public')->url('avatars/kasun.jpg');

        $this->get('/projects/donors')->assertInertia(fn (AssertableInertia $p) => $p->where('donors.0.name', 'Kasun Perera')->where('donors.0.avatar', $url));
        $this->get('/projects/sponsors')->assertInertia(fn (AssertableInertia $p) => $p
            ->where('sponsors.0.name', 'Lanka Hardware')->where('sponsors.0.avatar', null)
            ->where('sponsors.1.avatar', $url));
    }
}
