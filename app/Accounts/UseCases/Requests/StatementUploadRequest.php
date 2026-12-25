<?php

declare(strict_types=1);

namespace App\Accounts\UseCases\Requests;

use Illuminate\Http\UploadedFile;
use Spatie\LaravelData\Attributes\MapInputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** The bank's statement, as saved from online banking. */
#[MapInputName(SnakeCaseMapper::class)]
final class StatementUploadRequest extends Data
{
    public function __construct(public UploadedFile $file) {}

    public static function rules(): array
    {
        return ['file' => ['required', 'file', 'max:5120', 'extensions:csv,txt,xlsx']];
    }

    public static function messages(): array
    {
        return [
            'file.required' => 'Choose the statement file.',
            'file.extensions' => 'Save the statement as CSV or Excel (.xlsx) from online banking.',
            'file.max' => 'The file is too large. Use one under 5 MB.',
        ];
    }
}
