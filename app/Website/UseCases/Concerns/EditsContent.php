<?php

declare(strict_types=1);

namespace App\Website\UseCases\Concerns;

use App\IAM\Entities\Models\User;
use App\IAM\Entities\Role;
use App\Website\Entities\ContentSchema;
use App\Website\Entities\ContentTypes;
use App\Website\Entities\Models\ContentEntry;
use App\Website\UseCases\Exceptions\WebsiteException;
use Illuminate\Support\Facades\Validator;

/** What every content editor's interactor shares: who may edit, and the type and entry being edited. */
trait EditsContent
{
    private function authorise(User $user): void
    {
        if (! $user->holds(Role::ContentEditor, Role::SuperAdmin)) {
            throw WebsiteException::onlyEditors();
        }
    }

    /** @return array<string, mixed> */
    private function single(string $type): array
    {
        $definition = ContentTypes::get($type);

        return $definition['kind'] === 'single' ? $definition : throw WebsiteException::unknownContentType();
    }

    /** @return array<string, mixed> */
    private function collection(string $type): array
    {
        $definition = ContentTypes::get($type);

        return $definition['kind'] === 'collection' ? $definition : throw WebsiteException::unknownContentType();
    }

    /** An entry of this collection: an id from another collection is not found here. */
    private function entryOf(string $type, string $entryId): ContentEntry
    {
        return ContentEntry::query()->where('type', $type)->find($entryId) ?? throw WebsiteException::entryNotFound();
    }

    /**
     * Checks the content against the type's fields, with the fields' own labels
     * in the messages ("The Goal field is required."), and tidies it.
     *
     * @param  array<string, mixed>  $definition
     * @return array<string, mixed>
     */
    private function validContent(array $definition, mixed $data): array
    {
        $input = ['data' => ContentSchema::withoutBlankParagraphs($definition['fields'], $data)];
        $validated = Validator::make($input, ContentSchema::rules($definition['fields']), [], $this->attributeNames($definition['fields']))->validate();

        return ContentSchema::clean($definition['fields'], $validated['data']);
    }

    /** @return array<string, string> */
    private function attributeNames(array $fields, string $prefix = 'data'): array
    {
        $names = [];
        foreach ($fields as $f) {
            $key = "{$prefix}.{$f['name']}";
            $names[$key] = $f['label'];
            if (in_array($f['type'], ['group', 'repeater'], true)) {
                $names += $this->attributeNames($f['fields'], $f['type'] === 'repeater' ? "{$key}.*" : $key);
            }
        }

        return $names;
    }

    /** @return array<string, mixed> what the editor's pages need to know about a type */
    private function typeProps(string $key, array $definition): array
    {
        return ['key' => $key] + collect($definition)->only(['label', 'description', 'kind', 'url', 'fields', 'columns'])->all();
    }

    /** @return array{at: ?string, by: ?string}|null */
    private function stamp(?ContentEntry $entry): ?array
    {
        return $entry ? ['at' => $entry->updated_at?->toIso8601String(), 'by' => $entry->editor?->name] : null;
    }
}
