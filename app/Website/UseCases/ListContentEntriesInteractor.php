<?php

declare(strict_types=1);

namespace App\Website\UseCases;

use App\IAM\Entities\Models\User;
use App\Website\Entities\Models\ContentEntry;
use App\Website\UseCases\Concerns\EditsContent;

/** A collection's entries in website order, showing the type's chosen columns. */
final readonly class ListContentEntriesInteractor
{
    use EditsContent;

    /** @return array{type: array<string, mixed>, entries: list<array<string, mixed>>} */
    public function execute(User $user, string $type): array
    {
        $this->authorise($user);
        $definition = $this->collection($type);

        return [
            'type' => $this->typeProps($type, $definition),
            'entries' => ContentEntry::query()->with('editor:id,name')->where('type', $type)->orderBy('position')->get()
                ->map(fn (ContentEntry $e) => [
                    'id' => $e->id,
                    'columns' => collect($definition['columns'])->mapWithKeys(fn (string $c) => [$c => $this->display($definition, $c, $e->data[$c] ?? null)]),
                    'updated' => $this->stamp($e),
                ])->all(),
        ];
    }

    /** A select field shows its label ("Event"), not its stored value ("event"). */
    private function display(array $definition, string $column, mixed $value): mixed
    {
        $field = collect($definition['fields'])->firstWhere('name', $column);

        return $field && $field['type'] === 'select' ? ($field['options'][$value] ?? $value) : $value;
    }
}
