<?php

declare(strict_types=1);

return [
    /*
     * Which payment gateway takes online payments. None is chosen yet, so the
     * only one is "fake": a pretend payment page for testing, which moves no
     * money. It works only when APP_ENV is local or testing; anywhere else
     * online payment is switched off, whatever this says.
     */
    'gateway' => env('PAYMENT_GATEWAY', 'fake'),

    /* How long the places in an unpaid online order are kept for the buyer. */
    'hold_minutes' => (int) env('PAYMENT_HOLD_MINUTES', 15),
];
