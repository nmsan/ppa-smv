<?php

declare(strict_types=1);

namespace App\Events\Entities;

/** What an event's file is, so the Documents tab can group them. */
enum DocumentKind: string
{
    case Poster = 'poster';
    case Agreement = 'agreement';
    case Quotation = 'quotation';
    case Minutes = 'minutes';
    case Photo = 'photo';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Poster => 'Poster or flyer',
            self::Agreement => 'Agreement or contract',
            self::Quotation => 'Quotation',
            self::Minutes => 'Minutes or report',
            self::Photo => 'Photo',
            self::Other => 'Other',
        };
    }

    /** @return list<array{value: string, label: string}> */
    public static function options(): array
    {
        return array_map(fn (self $k) => ['value' => $k->value, 'label' => $k->label()], self::cases());
    }
}
