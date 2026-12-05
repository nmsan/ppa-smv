<?php

declare(strict_types=1);

namespace App\Events\IO\Mail;

use App\Events\UseCases\Contracts\EventNotifier;
use App\Events\UseCases\Responses\NoticeEmail;
use Illuminate\Support\Facades\Mail;

/** Sends through whichever mailer .env names (MAIL_MAILER), at once, so the log says only what the mail server took. */
final class LaravelEventNotifier implements EventNotifier
{
    public function send(NoticeEmail $notice): void
    {
        Mail::to($notice->to, $notice->name)->send(new EventNoticeMail($notice));
    }
}
