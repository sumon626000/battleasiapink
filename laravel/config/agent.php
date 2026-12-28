<?php
return [
    'manual' => env('AGENT_MANUAL_ENABLED',false),
    'treasury' => (int) env('AGENT_COMMISSION_WALLET_ID',0),
    'order_max' => (int) env('AGENT_ORDER_MAX',1000),
    'daily_max' => (int) env('AGENT_CUSTOMER_DAILY_MAX',3000),
];
