<?php

declare(strict_types=1);

namespace App\Events\Entities;

/** Where an online order is: waiting for payment, paid, or not, and refunded when the places had gone. */
enum OrderStatus: string
{
    case Pending = 'pending';
    case Paid = 'paid';
    case Declined = 'declined';
    case Cancelled = 'cancelled';
    /** Paid after its hold ran out, when the places had gone: the treasurer refunds it. */
    case NeedsRefund = 'needs_refund';
    /** The treasurer has refunded it. */
    case Refunded = 'refunded';
}
