<?php

declare(strict_types=1);

namespace App\Events\Entities;

enum TaskPriority: string
{
    case Low = 'low';
    case Normal = 'normal';
    case High = 'high';
}
