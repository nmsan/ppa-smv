<?php

declare(strict_types=1);

namespace App\Membership\Entities;

enum MembershipCategory: string
{
    case Annual = 'annual';
    case Life = 'life';
    case Honorary = 'honorary';
}
