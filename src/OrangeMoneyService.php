<?php

namespace Tmoh\OrangeMoney;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Tmoh\OrangeMoney\Contracts\OrangeMoneyGateway;
use Tmoh\OrangeMoney\Data\Mandate;
use Tmoh\OrangeMoney\Data\Transaction;
use Tmoh\OrangeMoney\Enums\TransactionStatus;
use Tmoh\OrangeMoney\Enums\TransactionType;
use Tmoh\OrangeMoney\Exceptions\InvalidRequestException;
use Tmoh\OrangeMoney\Exceptions\TooManyRequestsException;

class OrangeMoneyService implements OrangeMoneyGateway
{
    private const COUNTRIES = ['gn', 'sx'];

    private const PEER_ID_TYPES = ['msisdn', 'alias'];

    private const MANDATE_ID = '/^[-.A-Za-z0-9\s+\/?:(),"]{1,35}$/';

    private const MAX_AMOUNT = 999999999.99;

    /** HTTP statuses that do not tell whether the operation happened. */
    private const AMBIGUOUS = [408, 409];

    private string $country;

    public function __construct(
        private readonly OrangeMoneyClient $client,
        string $country = 'gn',
        private readonly string $currency = 'GNF',
    ) {
        $this->country = $this->assertCountry($country);
    }

    public function country(string $country): static
    {
        $clone = clone $this;
        $clone->country = $this->assertCountry($country);

        return $clone;
    }

    public function credit(string $peerId, int|float $amount, string $transactionId, ?string $currency = null, string $peerIdType = 'msisdn', ?int $serviceTimeout = null): Transaction
    {
        return $this->transfer(TransactionType::Credit, $peerId, $peerIdType, $amount, $transactionId, $currency, $serviceTimeout);
    }

    public function debit(string $peerId, int|float $amount, string $transactionId, ?string $currency = null, string $peerIdType = 'msisdn', ?int $serviceTimeout = null): Transaction
    {
        return $this->transfer(TransactionType::Debit, $peerId, $peerIdType, $amount, $transactionId, $currency, $serviceTimeout);
    }

    public function withdraw(string $peerId, int|float $amount, string $transactionId, ?string $currency = null, string $peerIdType = 'msisdn', ?int $serviceTimeout = null): Transaction
    {
        return $this->transfer(TransactionType::Withdraw, $peerId, $peerIdType, $amount, $transactionId, $currency, $serviceTimeout);
    }

    public function directDebit(string $mandateId, int|float $amount, string $transactionId, ?string $currency = null, ?int $serviceTimeout = null): Transaction
    {
        $this->assertMandateId($mandateId);

        return $this->transfer(TransactionType::DirectDebit, $mandateId, 'mandateId', $amount, $transactionId, $currency, $serviceTimeout);
    }

    public function transactionStatus(string $transactionId, TransactionType $type): Transaction
    {
        $this->assertTransactionId($transactionId);

        try {
            $response = $this->client->send("{$this->country}/{$type->value}/transactions/".rawurlencode($transactionId));
        } catch (ConnectionException $e) {
            return new Transaction($transactionId, $type, TransactionStatus::Unknown, message: $e->getMessage());
        }

        $this->assertNotThrottled($response);

        // A failed lookup says nothing about the transaction itself.
        return $response->successful()
            ? $this->fromResponse($transactionId, $type, $response)
            : new Transaction($transactionId, $type, TransactionStatus::Unknown, message: $this->errorOf($response), httpStatus: $response->status(), raw: $this->bodyOf($response));
    }

    public function initMandate(string $msisdn, string $mandateId, string $validUntil, string $debitorIdOnCreditorSide, ?string $currency = null): Mandate
    {
        if (! preg_match('/^\d{1,15}$/', $msisdn)) {
            throw new InvalidRequestException('Invalid msisdn: digits only, 15 at most.');
        }

        $this->assertMandateId($mandateId);

        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $validUntil)) {
            throw new InvalidRequestException('Invalid validUntil: expected YYYY-MM-DD.');
        }

        try {
            $response = $this->client->send("{$this->country}/directdebitAuthorizationInit", [
                'msisdn' => $msisdn,
                'currency' => $currency ?? $this->currency,
                'mandateId' => $mandateId,
                'validUntil' => $validUntil,
                'debitorIdOnCreditorSide' => $debitorIdOnCreditorSide,
            ]);
        } catch (ConnectionException $e) {
            return new Mandate(false, $mandateId, message: $e->getMessage());
        }

        $this->assertNotThrottled($response);

        $body = $this->bodyOf($response) ?? [];
        $code = data_get($body, 'result.code');
        $accepted = $response->successful() && ($code === null || in_array((int) $code, [0, 201], true));

        return new Mandate(
            $accepted,
            $mandateId,
            referenceId: data_get($body, 'referenceId'),
            message: data_get($body, 'result.message') ?? data_get($body, 'result.description') ?? ($accepted ? null : $this->errorOf($response)),
            raw: $body,
        );
    }

    public function mandateStatus(string $mandateId): Mandate
    {
        $this->assertMandateId($mandateId);

        try {
            $response = $this->client->send("{$this->country}/directdebitAuthorization/details/".rawurlencode($mandateId));
        } catch (ConnectionException $e) {
            return new Mandate(false, $mandateId, message: $e->getMessage());
        }

        $this->assertNotThrottled($response);

        $body = $this->bodyOf($response) ?? [];

        return new Mandate(
            $response->successful(),
            $mandateId,
            status: data_get($body, 'status'),
            currency: data_get($body, 'currency'),
            validUntil: data_get($body, 'validUntil'),
            message: data_get($body, 'message') ?? ($response->successful() ? null : $this->errorOf($response)),
            raw: $body,
        );
    }

    private function transfer(TransactionType $type, string $peerId, string $peerIdType, int|float $amount, string $transactionId, ?string $currency, ?int $serviceTimeout): Transaction
    {
        if ($type !== TransactionType::DirectDebit && ! in_array($peerIdType, self::PEER_ID_TYPES, true)) {
            throw new InvalidRequestException("Invalid peerIdType '{$peerIdType}'.");
        }

        if ($peerId === '') {
            throw new InvalidRequestException('The peerId is required.');
        }

        if ($amount <= 0 || $amount > self::MAX_AMOUNT) {
            throw new InvalidRequestException('The amount must be greater than 0 and at most '.self::MAX_AMOUNT.'.');
        }

        $this->assertTransactionId($transactionId);

        $payload = [
            'peerId' => $peerId,
            'peerIdType' => $peerIdType,
            'amount' => $amount,
            'currency' => $currency ?? $this->currency,
            'transactionId' => $transactionId,
        ];

        if ($serviceTimeout !== null) {
            $payload['serviceTimeout'] = $serviceTimeout;
        }

        try {
            $response = $this->client->send("{$this->country}/{$type->value}", $payload);
        } catch (ConnectionException $e) {
            // The request may have reached Orange before the connection dropped.
            return new Transaction($transactionId, $type, TransactionStatus::Unknown, message: $e->getMessage());
        }

        $this->assertNotThrottled($response);

        if ($response->successful()) {
            return $this->fromResponse($transactionId, $type, $response);
        }

        $rejected = $response->clientError() && ! in_array($response->status(), self::AMBIGUOUS, true);

        return new Transaction(
            $transactionId,
            $type,
            $rejected ? TransactionStatus::Failed : TransactionStatus::Unknown,
            message: $this->errorOf($response),
            httpStatus: $response->status(),
            raw: $this->bodyOf($response),
        );
    }

    private function fromResponse(string $transactionId, TransactionType $type, Response $response): Transaction
    {
        $body = $this->bodyOf($response);

        if ($body === null) {
            return new Transaction($transactionId, $type, TransactionStatus::Unknown, message: 'Unreadable response.', httpStatus: $response->status());
        }

        // Orange omits the status on some accepted requests: they are pending.
        $status = isset($body['status']) && $body['status'] !== ''
            ? TransactionStatus::fromOrange((string) $body['status'])
            : TransactionStatus::Pending;

        return new Transaction(
            $transactionId,
            $type,
            $status,
            txnId: data_get($body, 'transactionData.txnId'),
            message: data_get($body, 'message'),
            httpStatus: $response->status(),
            raw: $body,
        );
    }

    /**
     * @return array<string, mixed>|null
     */
    private function bodyOf(Response $response): ?array
    {
        $body = $response->json();

        return is_array($body) ? $body : null;
    }

    private function errorOf(Response $response): string
    {
        return (string) (data_get($this->bodyOf($response), 'message') ?: 'HTTP '.$response->status());
    }

    private function assertNotThrottled(Response $response): void
    {
        if ($response->status() === 429) {
            throw new TooManyRequestsException($this->errorOf($response));
        }
    }

    private function assertCountry(string $country): string
    {
        if (! in_array($country, self::COUNTRIES, true)) {
            throw new InvalidRequestException("Invalid country '{$country}': use gn (Guinea) or sx (sandbox).");
        }

        return $country;
    }

    private function assertTransactionId(string $transactionId): void
    {
        if (trim($transactionId) === '') {
            throw new InvalidRequestException('The transactionId is required.');
        }
    }

    private function assertMandateId(string $mandateId): void
    {
        if (! preg_match(self::MANDATE_ID, $mandateId)) {
            throw new InvalidRequestException('Invalid mandateId (35 characters at most).');
        }
    }
}
