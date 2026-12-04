<?php

declare(strict_types=1);

namespace App\Events\Tests;

use App\Events\Entities\EventStatus;
use App\Events\Entities\Models\Event;
use App\Events\Entities\Models\TicketSale;
use App\Events\Entities\Models\TicketType;
use App\Events\Entities\PaymentMethod;
use App\Events\IO\Tickets\DrawnTicketRenderer;
use App\Events\UseCases\EventAccess;
use App\Events\UseCases\Requests\TicketArtworkRequest;
use App\Events\UseCases\ShowTicketInteractor;
use App\Events\UseCases\UploadTicketArtworkInteractor;
use App\Foundation\Entities\Money;
use App\Foundation\Testing\FakeImageStore;
use App\Foundation\Testing\TestCase;
use App\IAM\Entities\Models\User;
use App\IAM\Entities\Role;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\Test;

/** The ticket as a picture and a PDF, and the artwork behind it. */
final class TicketGraphicsTest extends TestCase
{
    private User $treasurer;

    private Event $event;

    private TicketType $couple;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        CarbonImmutable::setTestNow('2027-01-10 10:00');
        $this->treasurer = User::factory()->create();
        $this->treasurer->assignRole(Role::Treasurer->value);
        $this->event = Event::plan('Dinner dance 2027 with a rather long name for the stub', CarbonImmutable::parse('2027-03-15 19:00'),
            'Waters Edge, Battaramulla', null, null, null, $this->treasurer);
        $this->event->status = EventStatus::OnSale;
        $this->event->save();
        $this->couple = TicketType::define($this->event, 'Couple', Money::fromRupees(15000), 2, null, false, '#f0d27a');
        $this->couple->save();
    }

    private function ticketCode(?string $void = null): string
    {
        $sale = TicketSale::record($this->event, 'Ruwan Dias', '0771234567', null, null, PaymentMethod::Cash, null, null,
            [[$this->couple, 1]], $this->treasurer);
        $sale->save();
        $tickets = $sale->issueTickets();
        if ($void !== null) {
            $sale->void($void, $this->treasurer);
        }

        return $tickets[0]->code;
    }

    private function card(string $code): mixed
    {
        return app(ShowTicketInteractor::class)->execute($code);
    }

    #[Test]
    public function when_a_ticket_is_drawn_then_it_is_a_landscape_png(): void
    {
        $png = app(DrawnTicketRenderer::class)->png($this->card($this->ticketCode()));

        $this->assertStringStartsWith("\x89PNG", $png);
        $image = imagecreatefromstring($png);
        $this->assertSame([1500, 600], [imagesx($image), imagesy($image)]);
    }

    #[Test]
    public function when_the_event_has_artwork_then_the_ticket_is_drawn_with_it(): void
    {
        Storage::disk('public')->putFileAs('events', UploadedFile::fake()->image('poster.png', 1200, 800), 'poster.png');
        $this->event->forceFill(['artwork_path' => 'events/poster.png'])->save();

        $card = $this->card($this->ticketCode());

        $this->assertSame('events/poster.png', $card->artworkPath);
        $this->assertStringStartsWith("\x89PNG", app(DrawnTicketRenderer::class)->png($card));
    }

    #[Test]
    public function when_a_ticket_type_has_its_own_artwork_then_its_tickets_use_it_instead_of_the_events(): void
    {
        $this->event->forceFill(['artwork_path' => 'events/poster.png'])->save();
        $this->couple->forceFill(['artwork_path' => 'events/gold.png'])->save();

        $this->assertSame('events/gold.png', $this->card($this->ticketCode())->artworkPath);
    }

    #[Test]
    public function when_the_artwork_file_is_missing_then_the_plain_design_is_drawn(): void
    {
        $this->event->forceFill(['artwork_path' => 'events/gone.png'])->save();

        $this->assertStringStartsWith("\x89PNG", app(DrawnTicketRenderer::class)->png($this->card($this->ticketCode())));
    }

    #[Test]
    public function when_a_cancelled_ticket_is_drawn_then_it_still_draws(): void
    {
        $card = $this->card($this->ticketCode(void: 'Paid twice'));

        $this->assertSame('cancelled', $card->status);
        $this->assertStringStartsWith("\x89PNG", app(DrawnTicketRenderer::class)->png($card));
    }

    #[Test]
    public function when_tickets_are_put_in_a_pdf_then_it_is_a_pdf(): void
    {
        $pdf = app(DrawnTicketRenderer::class)->pdf([$this->card($this->ticketCode()), $this->card($this->ticketCode())]);

        $this->assertStringStartsWith('%PDF', $pdf);
    }

    #[Test]
    public function when_a_ticket_is_shown_then_its_qr_code_holds_its_link(): void
    {
        $code = $this->ticketCode();

        $this->assertSame(url('/t/'.$code), $this->card($code)->url);
        $this->assertStringContainsString('<svg', app(DrawnTicketRenderer::class)->qrSvg($this->card($code)->url));
    }

    #[Test]
    public function when_new_artwork_is_uploaded_then_the_old_file_is_deleted(): void
    {
        $images = new FakeImageStore;
        $upload = new UploadTicketArtworkInteractor(app(EventAccess::class), $images);

        $upload->execute($this->treasurer, $this->event->id, new TicketArtworkRequest(UploadedFile::fake()->image('one.jpg')));
        $upload->execute($this->treasurer, $this->event->id, new TicketArtworkRequest(UploadedFile::fake()->image('two.jpg')));

        $this->assertSame(['events/'.$this->event->id.'/one.jpg'], $images->deleted);
        $this->assertSame('events/'.$this->event->id.'/two.jpg', $this->event->fresh()->artwork_path);
    }
}
