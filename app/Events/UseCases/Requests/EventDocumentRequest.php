<?php

declare(strict_types=1);

namespace App\Events\UseCases\Requests;

use App\Events\Entities\DocumentKind;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Rule;
use Spatie\LaravelData\Attributes\MapInputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** A file for the event: what it is, a name people will recognise, and the file. */
#[MapInputName(SnakeCaseMapper::class)]
final class EventDocumentRequest extends Data
{
    public function __construct(
        public UploadedFile $file,
        public DocumentKind $kind,
        public ?string $title = null,
    ) {}

    public static function rules(): array
    {
        return [
            'file' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png,webp,heic,doc,docx,xls,xlsx,ppt,pptx,csv,txt', 'max:20480'],
            'kind' => ['required', Rule::enum(DocumentKind::class)],
            'title' => ['nullable', 'string', 'max:150'],
        ];
    }

    public static function messages(): array
    {
        return [
            'file.required' => 'Choose the file.',
            'file.mimes' => 'Use a PDF, a photo, or a Word, Excel or PowerPoint file.',
            'file.max' => 'The file is too large. Use one under 20 MB.',
            'kind.required' => 'Say what kind of document it is.',
        ];
    }

    /** @return array<string, mixed> */
    public static function prepareForPipeline(array $properties): array
    {
        if (is_string($properties['title'] ?? null) && trim($properties['title']) === '') {
            $properties['title'] = null;
        }

        return $properties;
    }

    /** The title given, or the file's name without its extension. */
    public function title(): string
    {
        return $this->title !== null ? trim($this->title) : pathinfo($this->file->getClientOriginalName(), PATHINFO_FILENAME);
    }
}
