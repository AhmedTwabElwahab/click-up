<?php

return [
    'bank_commission' => [
        'debit_account' => env('TOOLS_COMMISSION_DEBIT_ACCOUNT', '3219010001'),
        'debit_cost_center' => env('TOOLS_COMMISSION_DEBIT_COST_CENTER', '106'),
        'fee_cost_center' => env('TOOLS_COMMISSION_FEE_COST_CENTER', env('TOOLS_COMMISSION_DEBIT_COST_CENTER', '106')),
        'credit_account' => env('TOOLS_COMMISSION_CREDIT_ACCOUNT', '1112010002'),
        'credit_analytical_account' => env('TOOLS_COMMISSION_CREDIT_ANALYTICAL', '2'),
        'currency' => env('TOOLS_COMMISSION_CURRENCY', 'SAR'),
    ],
    'vendor_reconciliation' => [
        'vendor_account' => env('TOOLS_VENDOR_PAYABLE_ACCOUNT', '2111010001'),
        'purchases_account' => env('TOOLS_VENDOR_PURCHASES_ACCOUNT', '4111010001'),
        'returns_account' => env('TOOLS_VENDOR_RETURNS_ACCOUNT', '4112010001'),
        'cost_center' => env('TOOLS_VENDOR_COST_CENTER', '106'),
        'currency' => env('TOOLS_VENDOR_CURRENCY', 'SAR'),
    ],
];
