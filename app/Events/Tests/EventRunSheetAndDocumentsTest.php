<?php

declare(strict_types=1);

namespace App\Events\Tests;

use App\Events\Entities\EventStatus;
use App\Events\Entities\Models\Event;
use App\Events\Entities\Models\EventCommitteeMember;
use App\Events\Entities\Models\EventDocument;
use App\Events\Testing\FakeDocumentStore;
use App\Events\UseCases\AddScheduleItemInteractor;
use App\Events\UseCases\Contracts\DocumentStore;
use App\Events\UseCases\DeleteEventDocumentInteractor;
use App\Events\UseCases\DeleteScheduleItemInteractor;
use App\Events\UseCases\DownloadEventDocumentInteractor;
use App\Events\UseCases\DownloadRunSheetPdfInteractor;
use App\Events\UseCases\Exceptions\EventsException;
use App\Events\UseCases\GetRunSheetInteractor;
use App\Events\UseCases\ListEventDocumentsInteractor;
use App\Events\UseCases\Requests\EventDocumentRequest;
use App\Events\UseCases\Requests\ScheduleItemRequest;
use App\Events\UseCases\UpdateScheduleItemInteractor;
use App\Events\UseCases\UploadEventDocumentInteractor;
use App\Foundation\Testing\TestCase;
use App\IAM\Entities\Models\User;
use App\IAM\Entities\Role;
use App\Membership\Entities\Models\Member;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\Test;

/** The run sheet for the day of an event, and the files kept with it. */
final class EventRunSheetAndDocumentsTest extends TestCase
{
    private Event $event;

    private User $treasurer;

    private User $admin;

    private User $otherAdmin;

    private EventCommitteeMember $kamal;

    private FakeDocumentStore $store;

    protected function setUp(): void
    {
        parent::setUp();

        CarbonImmutable::setTestNow('2027-03-01 10:00');
        $this->treasurer = User::factory()->create();
        $this->treasurer->assignRole(Role::Treasurer->value);
        $this->admin = User::factory()->create(['name' => 'Sunil Admin']);
        $this->admin->assignRole(Role::EventAdmin->value);
        $this->otherAdmin = User::factory()->create();
        $this->otherAdmin->assignRole(Role::EventAdmin->value);

        $this->event = Event::plan('Dinner dance 2027', CarbonImmutable::parse('2027-03-15 19:00'), 'Waters Edge', null, null, null, $this->treasurer);
        $this->event->status = EventStatus::OnSale;
        $this->event->save();
        $this->event->admins()->attach([$this->admin->id, $this->otherAdmin->id]);

        $member = Member::factory()->create(['full_name' => 'Kamal Silva', 'phone' => '0771112222']);
        $this->kamal = EventCommitteeMember::query()->create(['event_id' => $this->event->id, 'member_id' => $member->id, 'responsibility' => 'Music']);

        $this->store = new FakeDocumentStore;
        $this->app->instance(DocumentStore::class, $this->store);
    }

    /** @param  array<string, mixed>  $fields */
    private function line(array $fields, ?User $by = null): string
    {
        return app(AddScheduleItemInteractor::class)->execute($by ?? $this->admin, $this->event->id, ScheduleItemRequest::validateAndCreate($fields))->id;
    }

    private function upload(string $name, ?User $by = null, string $kind = 'agreement', ?string $title = null): EventDocument
    {
        return app(UploadEventDocumentInteractor::class)->execute($by ?? $this->admin, $this->event->id, EventDocumentRequest::validateAndCreate([
            'file' => UploadedFile::fake()->create($name, 120, 'application/pdf'),
            'kind' => $kind,
            'title' => $title,
        ]));
    }

    #[Test]
    public function when_the_run_sheet_opens_then_lines_after_midnight_come_last(): void
    {
        $this->line(['starts_at' => '00:30', 'title' => 'Last song']);
        $this->line(['starts_at' => '19:00', 'ends_at' => '19:30', 'title' => 'Welcome drinks', 'lead_id' => $this->kamal->id]);
        $this->line(['starts_at' => '22:00', 'title' => 'Raffle draw']);
        $this->line(['starts_at' => '16:00', 'title' => 'Hall set-up']);

        $page = app(GetRunSheetInteractor::class)->execute($this->admin, $this->event->id);

        $this->assertSame(['Hall set-up', 'Welcome drinks', 'Raffle draw', 'Last song'], array_column($page['items'], 'title'));
        $this->assertSame('Kamal Silva', $page['items'][1]['lead']['name']);
        $this->assertSame([['id' => $this->kamal->id, 'name' => 'Kamal Silva', 'responsibility' => 'Music']], $page['committee']);
    }

    #[Test]
    public function when_a_line_is_given_to_someone_not_on_the_committee_then_it_is_refused(): void
    {
        try {
            $this->line(['starts_at' => '19:00', 'title' => 'Welcome', 'lead_id' => 'not-a-member']);
            $this->fail('A stranger led a line.');
        } catch (EventsException $e) {
            $this->assertSame('Choose someone on this event\'s committee.', $e->getMessage());
        }
    }

    #[Test]
    public function when_a_time_is_not_a_time_then_the_line_is_refused(): void
    {
        $this->expectException(ValidationException::class);
        $this->line(['starts_at' => '7pm', 'title' => 'Welcome']);
    }

    #[Test]
    public function when_a_line_is_changed_or_removed_then_the_run_sheet_follows(): void
    {
        $id = $this->line(['starts_at' => '19:00', 'title' => 'Welcome']);

        app(UpdateScheduleItemInteractor::class)->execute($this->admin, $this->event->id, $id, ScheduleItemRequest::validateAndCreate([
            'starts_at' => '19:15:00', 'title' => '  Welcome   speech ', 'notes' => 'President',
        ]));
        $page = app(GetRunSheetInteractor::class)->execute($this->admin, $this->event->id);
        $this->assertSame(['19:15', 'Welcome speech', 'President'], [$page['items'][0]['starts_at'], $page['items'][0]['title'], $page['items'][0]['notes']]);

        app(DeleteScheduleItemInteractor::class)->execute($this->admin, $this->event->id, $id);
        $this->assertSame([], app(GetRunSheetInteractor::class)->execute($this->admin, $this->event->id)['items']);
    }

    #[Test]
    public function when_the_event_is_over_then_the_run_sheet_is_kept_as_it_was(): void
    {
        $this->event->status = EventStatus::Held;
        $this->event->save();

        $this->expectException(EventsException::class);
        $this->line(['starts_at' => '19:00', 'title' => 'Welcome']);
    }

    #[Test]
    public function when_the_run_sheet_is_downloaded_then_it_is_a_pdf(): void
    {
        $this->line(['starts_at' => '19:00', 'title' => 'Welcome drinks', 'lead_id' => $this->kamal->id]);

        $file = app(DownloadRunSheetPdfInteractor::class)->execute($this->admin, $this->event->id);

        $this->assertSame('dinner-dance-2027-run-sheet.pdf', $file->filename);
        $this->assertStringStartsWith('%PDF', $file->contents);
    }

    #[Test]
    public function when_a_document_is_added_then_it_is_kept_privately_and_listed(): void
    {
        $document = $this->upload('Waters Edge contract.pdf', title: 'Hotel agreement');

        $page = app(ListEventDocumentsInteractor::class)->execute($this->admin, $this->event->id);

        $this->assertArrayHasKey($document->path, $this->store->files);
        $this->assertStringStartsWith('event-documents/'.$this->event->id.'/', $document->path);
        $this->assertSame('Hotel agreement', $page['documents'][0]['title']);
        $this->assertSame('Agreement or contract', $page['documents'][0]['kind_label']);
        $this->assertSame('Sunil Admin', $page['documents'][0]['uploaded_by']);
        $this->assertSame('Hotel agreement.pdf', app(DownloadEventDocumentInteractor::class)->execute($this->admin, $this->event->id, $document->id)->filename);
    }

    #[Test]
    public function when_a_document_has_no_title_then_it_takes_the_file_name(): void
    {
        $this->assertSame('Band quotation', $this->upload('Band quotation.pdf', kind: 'quotation')->title);
    }

    #[Test]
    public function when_the_event_is_over_then_documents_can_still_be_added(): void
    {
        $this->event->status = EventStatus::Held;
        $this->event->save();

        $this->assertSame('Minutes', $this->upload('Minutes.pdf', kind: 'minutes')->title);
    }

    #[Test]
    public function when_another_admin_removes_a_document_then_they_are_refused_but_the_treasurer_can(): void
    {
        $document = $this->upload('Waters Edge contract.pdf');

        try {
            app(DeleteEventDocumentInteractor::class)->execute($this->otherAdmin, $this->event->id, $document->id);
            $this->fail('Another admin removed the document.');
        } catch (EventsException $e) {
            $this->assertSame('Only the person who added a document, or the treasurer, can remove it.', $e->getMessage());
        }

        app(DeleteEventDocumentInteractor::class)->execute($this->treasurer, $this->event->id, $document->id);
        $this->assertSame([], $this->store->files);
        $this->assertSame(0, EventDocument::query()->count());
    }

    #[Test]
    public function when_someone_who_does_not_manage_the_event_asks_for_a_document_then_they_are_refused(): void
    {
        $document = $this->upload('Waters Edge contract.pdf');
        $stranger = User::factory()->create();
        $stranger->assignRole(Role::EventAdmin->value);

        $this->expectException(EventsException::class);
        app(DownloadEventDocumentInteractor::class)->execute($stranger, $this->event->id, $document->id);
    }

    #[Test]
    public function when_a_file_is_not_a_document_then_it_is_refused(): void
    {
        $this->expectException(ValidationException::class);
        app(UploadEventDocumentInteractor::class)->execute($this->admin, $this->event->id, EventDocumentRequest::validateAndCreate([
            'file' => UploadedFile::fake()->create('virus.exe', 10, 'application/x-msdownload'),
            'kind' => 'other',
        ]));
    }
}
