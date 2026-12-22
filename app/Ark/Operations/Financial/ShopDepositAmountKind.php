<?php

namespace App\Ark\Operations\Financial;

enum ShopDepositAmountKind: string
{
    case Full = 'full';
    case Percent = 'percent';
    case Fixed = 'fixed';
}
