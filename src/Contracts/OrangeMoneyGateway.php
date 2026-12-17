<?php

namespace Tmoh\OrangeMoney\Contracts;

use Tmoh\OrangeMoney\Data\Mandate;
use Tmoh\OrangeMoney\Data\Transaction;
use Tmoh\OrangeMoney\Enums\Country;
use Tmoh\OrangeMoney\Enums\TransactionType;

interface OrangeMoneyGateway
{
    /** Sends money to a wallet (cash-in, refund). */
    public function credit(string $msisdn, int|float $amount, string $transactionId, ?string $currency = null): Transaction;

    /** Charges a wallet; the customer confirms with their PIN. */
    public function debit(string $msisdn, int|float $amount, string $transactionId, ?string $currency = null): Transaction;

    /** Cash-out; the customer confirms with their PIN. */
    public function withdraw(string $msisdn, int|float $amount, string $transactionId, ?string $currency = null): Transaction;

    /** Charges a wallet under a mandate the customer approved earlier. */
    public function directDebit(string $mandateId, int|float $amount, string $transactionId, ?string $currency = null): Transaction;

    public function transactionStatus(string $transactionId, TransactionType $type): Transaction;

    public function initMandate(string $msisdn, string $mandateId, string $validUntil, string $debitorIdOnCreditorSide, ?string $currency = null): Mandate;

    public function mandateStatus(string $mandateId): Mandate;

    /** The same gateway, targeting another country and its currency. */
    public function country(Country|string $country): static;
}
