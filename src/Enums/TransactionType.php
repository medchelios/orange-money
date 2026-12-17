<?php

namespace Tmoh\OrangeMoney\Enums;

enum TransactionType: string
{
    case Credit = 'credit';
    case Debit = 'debit';
    case Withdraw = 'withdraw';
    case DirectDebit = 'directdebit';
}
