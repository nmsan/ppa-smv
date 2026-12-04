<?php

declare(strict_types=1);

namespace App\Events\IO\Mail;

use App\Events\UseCases\Contracts\TicketMailer;
use App\Events\UseCases\Responses\TicketEmail;
use Illuminate\Support\Facades\Mail;

/**
 * Sends through whichever mailer .env names (MAIL_MAILER). Sent at once rather
 * than queued, so the sale is marked sent only when the mail server took it.
 */
final class LaravelTicketMailer implements TicketMailer
{
    public function send(TicketEmail $email): void
    {
        Mail::to($email->to, $email->buyerName)->send(new TicketsMail($email));
    }
}
