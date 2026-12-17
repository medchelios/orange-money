<?php

namespace Tmoh\OrangeMoney\Facades;

use Illuminate\Support\Facades\Facade;
use Tmoh\OrangeMoney\Contracts\OrangeMoneyGateway;
use Tmoh\OrangeMoney\Data\Mandate;
use Tmoh\OrangeMoney\Data\Transaction;
use Tmoh\OrangeMoney\Enums\Country;
use Tmoh\OrangeMoney\Enums\TransactionType;

/**
 * @method static Transaction credit(string $msisdn, int|float $amount, string $transactionId, ?string $currency = null)
 * @method static Transaction debit(string $msisdn, int|float $amount, string $transactionId, ?string $currency = null)
 * @method static Transaction withdraw(string $msisdn, int|float $amount, string $transactionId, ?string $currency = null)
 * @method static Transaction directDebit(string $mandateId, int|float $amount, string $transactionId, ?string $currency = null)
 * @method static Transaction transactionStatus(string $transactionId, TransactionType $type)
 * @method static Mandate initMandate(string $msisdn, string $mandateId, string $validUntil, string $debitorIdOnCreditorSide, ?string $currency = null)
 * @method static Mandate mandateStatus(string $mandateId)
 * @method static OrangeMoneyGateway country(Country|string $country)
 */
class OrangeMoney extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return OrangeMoneyGateway::class;
    }
}
