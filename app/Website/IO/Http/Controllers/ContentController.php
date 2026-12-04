<?php

declare(strict_types=1);

namespace App\Website\IO\Http\Controllers;

use App\Foundation\IO\Http\Controllers\Controller;
use App\Website\Entities\ContentTypes;
use App\Website\UseCases\AddContentEntryInteractor;
use App\Website\UseCases\DeleteContentEntryInteractor;
use App\Website\UseCases\GetContentFormInteractor;
use App\Website\UseCases\ListContentEntriesInteractor;
use App\Website\UseCases\ListContentTypesInteractor;
use App\Website\UseCases\MoveContentEntryInteractor;
use App\Website\UseCases\Requests\MoveContentEntryRequest;
use App\Website\UseCases\Requests\SaveContentRequest;
use App\Website\UseCases\Requests\UploadContentImageRequest;
use App\Website\UseCases\SaveSinglePageInteractor;
use App\Website\UseCases\UpdateContentEntryInteractor;
use App\Website\UseCases\UploadContentImageInteractor;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Website content editor for the committee (content editors and super admins). Each action calls one interactor. */
class ContentController extends Controller
{
    public function index(Request $request, ListContentTypesInteractor $types): Response
    {
        return Inertia::render('admin/content/index', ['types' => $types->execute($request->user())]);
    }

    /** A single page's form, or a collection's list. */
    public function show(Request $request, string $type, ListContentEntriesInteractor $entries, GetContentFormInteractor $form): Response
    {
        if (ContentTypes::isCollection($type)) {
            return Inertia::render('admin/content/list', $entries->execute($request->user(), $type));
        }

        return Inertia::render('admin/content/edit', [
            ...$form->execute($request->user(), $type),
            'action' => route('admin.content.update-single', $type),
            'method' => 'put',
        ]);
    }

    public function updateSingle(Request $request, string $type, SaveSinglePageInteractor $save): RedirectResponse
    {
        $save->execute($request->user(), $type, SaveContentRequest::validateAndCreate($request->only('data')));

        return back()->with('success', ContentTypes::get($type)['label'].' saved. The website now shows your changes.');
    }

    public function create(Request $request, string $type, GetContentFormInteractor $form): Response
    {
        $props = $form->execute($request->user(), $type);
        abort_unless($props['type']['kind'] === 'collection', 404);

        return Inertia::render('admin/content/edit', [...$props, 'action' => route('admin.content.store', $type), 'method' => 'post']);
    }

    public function store(Request $request, string $type, AddContentEntryInteractor $add): RedirectResponse
    {
        $add->execute($request->user(), $type, SaveContentRequest::validateAndCreate($request->only('data')));

        return to_route('admin.content.show', $type)->with('success', 'Added. It is now on the website.');
    }

    public function edit(Request $request, string $type, string $entry, GetContentFormInteractor $form): Response
    {
        $props = $form->execute($request->user(), $type, $entry);
        abort_unless($props['type']['kind'] === 'collection', 404);

        return Inertia::render('admin/content/edit', [...$props, 'action' => route('admin.content.update', [$type, $entry]), 'method' => 'put']);
    }

    public function update(Request $request, string $type, string $entry, UpdateContentEntryInteractor $update): RedirectResponse
    {
        $update->execute($request->user(), $type, $entry, SaveContentRequest::validateAndCreate($request->only('data')));

        return to_route('admin.content.show', $type)->with('success', 'Saved. The website now shows your changes.');
    }

    public function destroy(Request $request, string $type, string $entry, DeleteContentEntryInteractor $delete): RedirectResponse
    {
        $delete->execute($request->user(), $type, $entry);

        return to_route('admin.content.show', $type)->with('success', 'Deleted from the website.');
    }

    public function move(Request $request, string $type, string $entry, MoveContentEntryInteractor $move): RedirectResponse
    {
        $move->execute($request->user(), $type, $entry, MoveContentEntryRequest::validateAndCreate($request->all()));

        return back();
    }

    public function upload(Request $request, UploadContentImageInteractor $upload): JsonResponse
    {
        return response()->json(['path' => $upload->execute($request->user(), UploadContentImageRequest::validateAndCreate($request->all()))]);
    }
}
