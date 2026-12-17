<?php

namespace Tmoh\OrangeMoney\Contracts;

use Tmoh\OrangeMoney\Data\Mandate;
use Tmoh\OrangeMoney\Data\Transaction;
use Tmoh\OrangeMoney\Enums\TransactionType;

interface OrangeMoneyGateway
{
    /** Sends money to a wallet. */
    public function credit(string $peerId, int|float $amount, string $transactionId, ?string $currency = null, string $peerIdType = 'msisdn', ?int $serviceTimeout = null): Transaction;

    /** Charges a wallet; the customer confirms on their phone. */
    public function debit(string $peerId, int|float $amount, string $transactionId, ?string $currency = null, string $peerIdType = 'msisdn', ?int $serviceTimeout = null): Transaction;

    public function withdraw(string $peerId, int|float $amount, string $transactionId, ?string $currency = null, string $peerIdType = 'msisdn', ?int $serviceTimeout = null): Transaction;

    /** Charges a wallet through a mandate accepted earlier. */
    public function directDebit(string $mandateId, int|float $amount, string $transactionId, ?string $currency = null, ?int $serviceTimeout = null): Transaction;

    public function transactionStatus(string $transactionId, TransactionType $type): Transaction;

    public function initMandate(string $msisdn, string $mandateId, string $validUntil, string $debitorIdOnCreditorSide, ?string $currency = null): Mandate;

    public function mandateStatus(string $mandateId): Mandate;

    /** The same gateway, targeting another country ("gn" or "sx"). */
    public function country(string $country): static;
}
