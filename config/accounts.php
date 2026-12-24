<?php

return [
    /*
     * The month the association's financial year starts in (1 = January).
     * Entry numbers run through a financial year (R2025-0001), so set this
     * before the books start. The committee decides it (accounts-plan, open question 1).
     */
    'financial_year_starts' => (int) env('ACCOUNTS_FINANCIAL_YEAR_STARTS', 1),
];
