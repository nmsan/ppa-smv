<?php

declare(strict_types=1);

namespace App\Events\Entities;

/** The kinds of event the association holds, for the events list and reports. */
enum EventCategory: string
{
    case Reunion = 'reunion';
    case Sports = 'sports';
    case Music = 'music';
    case Fundraiser = 'fundraiser';
    case Education = 'education';
    case SchoolProject = 'school_project';
    case Social = 'social';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Reunion => 'Reunion or get-together',
            self::Sports => 'Sports',
            self::Music => 'Music show',
            self::Fundraiser => 'Fundraiser',
            self::Education => 'Education or careers',
            self::SchoolProject => 'School project',
            self::Social => 'Social or community',
            self::Other => 'Other',
        };
    }
}
