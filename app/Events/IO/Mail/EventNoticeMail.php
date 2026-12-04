<?php

declare(strict_types=1);

namespace App\Events\IO\Mail;

use App\Events\UseCases\Responses\NoticeEmail;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

final class EventNoticeMail extends Mailable
{
    public function __construct(public readonly NoticeEmail $notice) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->notice->subject);
    }

    public function content(): Content
    {
        return new Content(view: 'mail.event-notice', with: ['notice' => $this->notice]);
    }
}
