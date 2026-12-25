<?php

return [
    /*
     * The month the association's financial year starts in (1 = January).
     * Entry numbers run through a financial year (R2025-0001), so set this
     * before the books start. The committee decides it (accounts-plan, open question 1).
     */
    'financial_year_starts' => (int) env('ACCOUNTS_FINANCIAL_YEAR_STARTS', 1),

    /*
     * A payment above this many rupees waits for the finance reviewer's
     * approval before it is posted. Empty means no payment needs approval.
     * The committee decides the amount (accounts-plan, open question 3).
     */
    'approval_limit' => env('ACCOUNTS_APPROVAL_LIMIT') === null || env('ACCOUNTS_APPROVAL_LIMIT') === '' ? null : (int) env('ACCOUNTS_APPROVAL_LIMIT'),
];
