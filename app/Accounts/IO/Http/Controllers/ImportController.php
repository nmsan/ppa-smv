<?php

declare(strict_types=1);

namespace App\Accounts\IO\Http\Controllers;

use App\Accounts\UseCases\DraftImportMappingInteractor;
use App\Accounts\UseCases\GetImportsInteractor;
use App\Accounts\UseCases\ImportSheetInteractor;
use App\Accounts\UseCases\Requests\DraftMappingRequest;
use App\Accounts\UseCases\Requests\ImportSheetRequest;
use App\Accounts\UseCases\SignOffImportInteractor;
use App\Foundation\IO\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Inertia\Inertia;
use Inertia\Response;

/** Bringing in the spreadsheet. Each action calls one interactor. */
class ImportController extends Controller
{
    public function index(Request $request, GetImportsInteractor $get): Response
    {
        return Inertia::render('admin/accounts/imports', $get->execute($request->user()));
    }

    public function draft(Request $request, DraftImportMappingInteractor $draft): HttpResponse
    {
        $file = $draft->execute($request->user(), DraftMappingRequest::validateAndCreate($request->all()));

        return response($file->contents, 200, [
            'Content-Type' => $file->mimeType.'; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="'.$file->filename.'"',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    /** A dry run answers with the page and what it found; a real import goes back with a message, or shows what stopped it. */
    public function store(Request $request, ImportSheetInteractor $import, GetImportsInteractor $get): Response|RedirectResponse
    {
        $result = $import->execute($request->user(), ImportSheetRequest::validateAndCreate($request->all()));
        if (! $result->dryRun && $result->ok()) {
            $count = count($result->entries);

            return to_route('admin.accounts.imports.index')->with('success', "Brought in {$count} entries. The finance reviewer signs the import off.");
        }

        return Inertia::render('admin/accounts/imports', [...$get->execute($request->user()), 'check' => $result->toArray()]);
    }

    public function signOff(Request $request, string $import, SignOffImportInteractor $signOff): RedirectResponse
    {
        $signed = $signOff->execute($request->user(), $import);

        return back()->with('success', "The import of {$signed->file_name} is signed off.");
    }
}
