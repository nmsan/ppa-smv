<?php

declare(strict_types=1);

namespace App\Membership\UseCases\Requests;

use App\Membership\Entities\MembershipCategory;
use App\Membership\Entities\MembershipStatus;
use Illuminate\Validation\Rule;
use Spatie\LaravelData\Attributes\MapInputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** What the member list was asked for: free-text search, filters, sort order and the page to return. */
#[MapInputName(SnakeCaseMapper::class)]
final class ListMembersRequest extends Data
{
    public const SORTS = ['name', 'number', 'batch', 'joined'];

    public const PER_PAGE = [25, 50, 100];

    public function __construct(
        public ?string $search = null,
        public ?string $status = null,
        public ?string $category = null,
        public ?int $batch = null,
        public ?string $source = null,
        public ?string $country = null,
        public string $sort = 'number',
        public string $direction = 'asc',
        public int $page = 1,
        public int $perPage = 25,
    ) {}

    public static function prepareForPipeline(array $properties): array
    {
        $properties = array_map(fn ($v) => is_string($v) && trim($v) === '' ? null : $v, $properties);
        $properties['search'] = isset($properties['search']) ? trim((string) $properties['search']) : null;

        return array_filter($properties, fn ($v) => $v !== null);
    }

    public static function rules(): array
    {
        return [
            'search' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', Rule::enum(MembershipStatus::class)],
            'category' => ['nullable', Rule::enum(MembershipCategory::class)],
            'batch' => ['nullable', 'integer', 'between:1940,2100'],
            'source' => ['nullable', 'in:application,register,secretary'],
            'country' => ['nullable', 'string', 'max:100'],
            'sort' => ['nullable', Rule::in(self::SORTS)],
            'direction' => ['nullable', 'in:asc,desc'],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', Rule::in(self::PER_PAGE)],
        ];
    }
}
