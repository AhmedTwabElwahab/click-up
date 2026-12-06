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
];
