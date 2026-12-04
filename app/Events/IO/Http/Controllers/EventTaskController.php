<?php

declare(strict_types=1);

namespace App\Events\IO\Http\Controllers;

use App\Events\UseCases\AssignEventTaskInteractor;
use App\Events\UseCases\CreateEventTaskInteractor;
use App\Events\UseCases\DeleteEventTaskInteractor;
use App\Events\UseCases\ListEventTasksInteractor;
use App\Events\UseCases\Requests\AssignEventTaskRequest;
use App\Events\UseCases\Requests\EventTaskRequest;
use App\Events\UseCases\Requests\TaskStatusRequest;
use App\Events\UseCases\SetEventTaskStatusInteractor;
use App\Events\UseCases\UpdateEventTaskInteractor;
use App\Foundation\IO\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** An event's Tasks tab. Each action calls one interactor. */
class EventTaskController extends Controller
{
    public function index(Request $request, string $event, ListEventTasksInteractor $list): Response
    {
        return Inertia::render('admin/events/tasks', $list->execute($request->user(), $event));
    }

    public function store(Request $request, string $event, CreateEventTaskInteractor $create): RedirectResponse
    {
        $task = $create->execute($request->user(), $event, EventTaskRequest::validateAndCreate($request->all()));

        return back()->with('success', $task->assignee_id === null ? 'Task added.' : 'Task added and sent to '.$task->assignee?->member->full_name.'.');
    }

    public function update(Request $request, string $event, string $task, UpdateEventTaskInteractor $update): RedirectResponse
    {
        $update->execute($request->user(), $event, $task, EventTaskRequest::validateAndCreate($request->all()));

        return back()->with('success', 'Task saved.');
    }

    public function assign(Request $request, string $event, string $task, AssignEventTaskInteractor $assign): RedirectResponse
    {
        $saved = $assign->execute($request->user(), $event, $task, AssignEventTaskRequest::validateAndCreate($request->all()));

        return back()->with('success', $saved->assignee_id === null ? 'Task has nobody now.' : 'Task given to '.$saved->assignee?->member->full_name.'.');
    }

    public function status(Request $request, string $event, string $task, SetEventTaskStatusInteractor $set): RedirectResponse
    {
        $saved = $set->execute($request->user(), $event, $task, TaskStatusRequest::validateAndCreate($request->all()));

        return back()->with('success', $saved->isDone() ? 'Marked done.' : 'Task reopened.');
    }

    public function destroy(Request $request, string $event, string $task, DeleteEventTaskInteractor $delete): RedirectResponse
    {
        $delete->execute($request->user(), $event, $task);

        return back()->with('success', 'Task deleted.');
    }
}
