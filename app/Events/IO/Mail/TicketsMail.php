<?php

declare(strict_types=1);

namespace App\Events\IO\Mail;

use App\Events\UseCases\Responses\TicketEmail;
use Illuminate\Mail\Attachment;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

final class TicketsMail extends Mailable
{
    public function __construct(public readonly TicketEmail $email) {}

    public function envelope(): Envelope
    {
        $count = count($this->email->tickets);

        return new Envelope(subject: "Your {$count} ".($count === 1 ? 'ticket' : 'tickets')." for {$this->email->eventName}");
    }

    public function content(): Content
    {
        return new Content(view: 'mail.tickets', with: ['email' => $this->email]);
    }

    /** @return list<Attachment> */
    public function attachments(): array
    {
        return [Attachment::fromData(fn () => $this->email->pdf, $this->email->pdfName)->withMime('application/pdf')];
    }
}
