<?php

declare(strict_types=1);

namespace App\Website\Tests;

use App\Foundation\Testing\TestCase;
use App\IAM\Entities\Models\User;
use App\IAM\Entities\Role;
use App\Website\Entities\Models\ContentEntry;
use App\Website\UseCases\SiteContent;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\Test;

final class ContentEditorTest extends TestCase
{
    private User $editor;

    protected function setUp(): void
    {
        parent::setUp();

        $this->artisan('content:import');
        $this->editor = User::factory()->create(['name' => 'Nimal Editor']);
        $this->editor->assignRole(Role::ContentEditor->value);
    }

    private function goalsData(): array
    {
        return ContentEntry::query()->where('type', 'goals')->first()->data;
    }

    #[Test]
    public function when_an_editor_opens_the_content_editor_then_every_editable_part_is_listed(): void
    {
        $this->actingAs($this->editor)->get('/admin/content')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('admin/content/index')->has('types', 9));
    }

    #[Test]
    public function when_someone_else_opens_the_content_editor_then_they_are_kept_out(): void
    {
        $member = User::factory()->create();
        $member->assignRole(Role::Member->value);

        $this->actingAs($member)->get('/admin/content')->assertForbidden();
        $this->actingAs($member)->put('/admin/content/goals', ['data' => $this->goalsData()])->assertForbidden();
        auth()->logout();
        $this->get('/admin/content')->assertRedirect('/login');
    }

    #[Test]
    public function when_an_editor_saves_a_page_then_it_shows_publicly_and_records_who_did_it(): void
    {
        $data = $this->goalsData();
        $data['items'][0]['text'] = 'Updated goal text for the association members.';

        $this->actingAs($this->editor)->put('/admin/content/goals', ['data' => $data])->assertSessionHasNoErrors();
        SiteContent::flush();

        $this->get('/association/goals')->assertInertia(fn (Assert $page) => $page
            ->where('goals.items.0.text', 'Updated goal text for the association members.')
            ->has('goals.items', 11));

        $activity = DB::table('activity_log')->where('log_name', 'content')->latest('id')->first();
        $this->assertSame($this->editor->id, $activity->causer_id);
    }

    #[Test]
    public function when_a_required_field_is_left_empty_then_the_error_names_the_field(): void
    {
        $data = $this->goalsData();
        $data['items'][2]['text'] = '';

        $this->actingAs($this->editor)->put('/admin/content/goals', ['data' => $data])
            ->assertSessionHasErrors(['data.items.2.text' => 'The Goal field is required.']);

        $this->assertNotSame('', $this->goalsData()['items'][2]['text']);
    }

    #[Test]
    public function when_an_image_was_not_uploaded_to_the_site_then_it_is_refused(): void
    {
        $data = ContentEntry::query()->where('type', 'history')->first()->data;
        $data['founder']['image'] = 'https://evil.example/x.jpg';

        $this->actingAs($this->editor)->put('/admin/content/history', ['data' => $data])
            ->assertSessionHasErrors('data.founder.image');
    }

    #[Test]
    public function when_an_event_is_added_with_a_poster_then_the_home_page_shows_it(): void
    {
        Storage::fake('public');

        $path = $this->actingAs($this->editor)
            ->postJson('/admin/content/uploads', ['image' => UploadedFile::fake()->image('poster.jpg', 800, 1200)])
            ->assertOk()
            ->json('path');
        $this->assertStringStartsWith('/storage/content/', $path);
        Storage::disk('public')->assertExists(str_replace('/storage/', '', $path));

        $this->post('/admin/content/news/entries', ['data' => [
            'type' => 'event',
            'title' => 'Annual get-together',
            'date' => now()->addMonth()->toDateString(),
            'deadline' => null,
            'image' => $path,
            'body' => ['All past pupils are welcome.', ''],
            'gallery' => [],
        ]])->assertRedirect('/admin/content/news');

        SiteContent::flush();
        $this->get('/')->assertInertia(fn (Assert $page) => $page
            ->where('events', fn ($events) => collect($events)->contains('title', 'Annual get-together')));

        $saved = ContentEntry::query()->where('type', 'news')->orderBy('position')->first();
        $this->assertSame('Annual get-together', $saved->data['title']);
        $this->assertSame(['All past pupils are welcome.'], $saved->data['body']);
    }

    #[Test]
    public function when_the_upload_is_not_an_image_then_it_is_refused(): void
    {
        $this->actingAs($this->editor)
            ->postJson('/admin/content/uploads', ['image' => UploadedFile::fake()->create('virus.php', 10, 'application/x-php')])
            ->assertUnprocessable();
    }

    #[Test]
    public function when_news_is_deleted_or_moved_then_the_list_follows(): void
    {
        $entries = ContentEntry::query()->where('type', 'news')->orderBy('position')->get();

        $this->actingAs($this->editor)->post("/admin/content/news/{$entries[1]->id}/move", ['direction' => 'up']);
        $this->assertSame($entries[1]->id, ContentEntry::query()->where('type', 'news')->orderBy('position')->first()->id);

        $this->delete("/admin/content/news/{$entries[0]->id}")->assertRedirect('/admin/content/news');
        $this->assertSame($entries->count() - 1, ContentEntry::query()->where('type', 'news')->count());
    }

    #[Test]
    public function when_the_type_is_unknown_or_the_entry_is_of_another_type_then_it_is_not_found(): void
    {
        $project = ContentEntry::query()->where('type', 'projects')->first();

        $this->actingAs($this->editor)->get('/admin/content/passwords')->assertNotFound();
        $this->get("/admin/content/news/{$project->id}/edit")->assertNotFound();
    }

    #[Test]
    public function when_the_import_runs_again_then_editors_work_is_kept(): void
    {
        $data = $this->goalsData();
        $data['intro'] = 'Edited by the committee.';
        $this->actingAs($this->editor)->put('/admin/content/goals', ['data' => $data]);

        $this->artisan('content:import');

        $this->assertSame('Edited by the committee.', $this->goalsData()['intro']);
    }

    #[Test]
    public function when_the_contact_page_is_saved_then_every_page_shows_the_new_bank_account(): void
    {
        $site = ContentEntry::query()->where('type', 'site')->first()->data;
        $site['bank']['account_number'] = '9999 00 11 22';
        $site['contacts'][1]['phone'] = '077 000 0000';

        $this->actingAs($this->editor)->put('/admin/content/site', ['data' => $site])->assertSessionHasNoErrors();
        SiteContent::flush();

        $this->get('/contact')->assertInertia(fn (Assert $page) => $page
            ->where('bank.account_number', '9999 00 11 22')
            ->where('site.contacts.1.phone', '077 000 0000'));
        $this->get('/projects/donors')->assertInertia(fn (Assert $page) => $page->where('bank.account_number', '9999 00 11 22'));
        $this->get('/projects')->assertInertia(fn (Assert $page) => $page->where('bank.account_number', '9999 00 11 22'));
    }
}
