<?php

declare(strict_types=1);

namespace App\Events\IO\Http\Controllers;

use App\Events\UseCases\AnnounceEventInteractor;
use App\Events\UseCases\GetEventNoticesInteractor;
use App\Events\UseCases\Requests\AnnounceEventRequest;
use App\Foundation\IO\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** An event's Notices tab: what has been sent, and announcing the event to members. */
class EventNoticesController extends Controller
{
    public function index(Request $request, string $event, GetEventNoticesInteractor $get): Response
    {
        return Inertia::render('admin/events/notices', $get->execute($request->user(), $event));
    }

    public function announce(Request $request, string $event, AnnounceEventInteractor $announce): RedirectResponse
    {
        $told = $announce->execute($request->user(), $event, AnnounceEventRequest::validateAndCreate($request->all()));

        return back()->with('success', $told === 0
            ? 'Nobody new to tell: everyone in that group has been told already.'
            : "Announcement sent to {$told} ".($told === 1 ? 'member' : 'members').'.');
    }
}
