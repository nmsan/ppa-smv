<?php

namespace App\Fundraising\Entities;

enum SupporterKind: string
{
    case Business = 'business';
    case Individual = 'individual';
}
