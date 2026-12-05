<?php

declare(strict_types=1);

namespace App\Events\Entities;

/** Where a piece of event work is. A done task can be reopened if it was ticked by mistake. */
enum TaskStatus: string
{
    case ToDo = 'to_do';
    case Doing = 'doing';
    case Done = 'done';

    public function label(): string
    {
        return match ($this) {
            self::ToDo => 'To do',
            self::Doing => 'In progress',
            self::Done => 'Done',
        };
    }
}
