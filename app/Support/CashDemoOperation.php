<?php

namespace App\Support;

enum CashDemoOperation: string
{
    case Open = 'open';
    case Sale = 'sale';
    case Refund = 'refund';
    case Position = 'position';
    case Close = 'close';
}
