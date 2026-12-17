<?php

namespace Tmoh\OrangeMoney;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Tmoh\OrangeMoney\Contracts\OrangeMoneyGateway;
use Tmoh\OrangeMoney\Data\Mandate;
use Tmoh\OrangeMoney\Data\Transaction;
use Tmoh\OrangeMoney\Enums\Country;
use Tmoh\OrangeMoney\Enums\TransactionStatus;
use Tmoh\OrangeMoney\Enums\TransactionType;
use Tmoh\OrangeMoney\Exceptions\InvalidRequestException;
use Tmoh\OrangeMoney\Exceptions\TooManyRequestsException;

class OrangeMoneyService implements OrangeMoneyGateway
{
    private const MSISDN = '/^\d{6,15}$/';

    private const MANDATE_ID = '/^[-.A-Za-z0-9\s+\/?:(),"]{1,35}$/';

    /** HTTP statuses that do not tell whether the operation happened. */
    private const AMBIGUOUS = [408, 409];

    private Country $country;

    public function __construct(
        private readonly OrangeMoneyClient $client,
        Country|string $country = Country::Guinea,
        private ?string $currency = null,
    ) {
        $this->country = $this->resolveCountry($country);
    }

    public function country(Country|string $country): static
    {
        $clone = clone $this;
        $clone->country = $this->resolveCountry($country);

        // A configured currency belongs to the configured country only.
        if ($clone->country !== $this->country) {
            $clone->currency = null;
        }

        return $clone;
    }

    public function credit(string $msisdn, int|float $amount, string $transactionId, ?string $currency = null): Transaction
    {
        $this->assertMsisdn($msisdn);

        return $this->transfer(TransactionType::Credit, $msisdn, 'msisdn', $amount, $transactionId, $currency);
    }

    public function debit(string $msisdn, int|float $amount, string $transactionId, ?string $currency = null): Transaction
    {
        $this->assertMsisdn($msisdn);

        return $this->transfer(TransactionType::Debit, $msisdn, 'msisdn', $amount, $transactionId, $currency);
    }

    public function withdraw(string $msisdn, int|float $amount, string $transactionId, ?string $currency = null): Transaction
    {
        $this->assertMsisdn($msisdn);

        return $this->transfer(TransactionType::Withdraw, $msisdn, 'msisdn', $amount, $transactionId, $currency);
    }

    public function directDebit(string $mandateId, int|float $amount, string $transactionId, ?string $currency = null): Transaction
    {
        $this->assertMandateId($mandateId);

        return $this->transfer(TransactionType::DirectDebit, $mandateId, 'mandateId', $amount, $transactionId, $currency);
    }

    public function transactionStatus(string $transactionId, TransactionType $type): Transaction
    {
        $this->assertTransactionId($transactionId);

        try {
            $response = $this->client->send("{$this->country->value}/{$type->value}/transactions/".rawurlencode($transactionId));
        } catch (ConnectionException $e) {
            return new Transaction($transactionId, $type, TransactionStatus::Unknown, message: $e->getMessage());
        }

        $this->assertNotThrottled($response);

        if ($response->successful()) {
            return $this->fromResponse($transactionId, $type, $response);
        }

        // 404 is Orange's answer for a transaction it never registered; any other
        // failed lookup says nothing about the transaction itself.
        return $this->error($transactionId, $type, $response->status() === 404 ? TransactionStatus::NotFound : TransactionStatus::Unknown, $response);
    }

    public function initMandate(string $msisdn, string $mandateId, string $validUntil, string $debitorIdOnCreditorSide, ?string $currency = null): Mandate
    {
        $this->assertMsisdn($msisdn);

        $this->assertMandateId($mandateId);

        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $validUntil)) {
            throw new InvalidRequestException('Invalid validUntil: expected YYYY-MM-DD.');
        }

        try {
            $response = $this->client->send("{$this->country->value}/directdebitAuthorizationInit", [
                'msisdn' => $msisdn,
                'currency' => $this->currencyFor($currency),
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
            $response = $this->client->send("{$this->country->value}/directdebitAuthorization/details/".rawurlencode($mandateId));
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

    private function transfer(TransactionType $type, string $peerId, string $peerIdType, int|float $amount, string $transactionId, ?string $currency): Transaction
    {
        if ($amount <= 0) {
            throw new InvalidRequestException('The amount must be greater than 0.');
        }

        $this->assertTransactionId($transactionId);

        try {
            $response = $this->client->send("{$this->country->value}/{$type->value}", [
                'peerId' => $peerId,
                'peerIdType' => $peerIdType,
                'amount' => $amount,
                'currency' => $this->currencyFor($currency),
                'transactionId' => $transactionId,
            ]);
        } catch (ConnectionException $e) {
            // The request may have reached Orange before the connection dropped.
            return new Transaction($transactionId, $type, TransactionStatus::Unknown, message: $e->getMessage());
        }

        $this->assertNotThrottled($response);

        if ($response->successful()) {
            return $this->fromResponse($transactionId, $type, $response);
        }

        // Orange documents every error as "not created", but a gateway 5xx can hide an
        // accepted request: report it unknown and let the status lookup settle it.
        $rejected = $response->clientError() && ! in_array($response->status(), self::AMBIGUOUS, true);

        return $this->error($transactionId, $type, $rejected ? TransactionStatus::Failed : TransactionStatus::Unknown, $response);
    }

    private function error(string $transactionId, TransactionType $type, TransactionStatus $status, Response $response): Transaction
    {
        $body = $this->bodyOf($response);
        $code = data_get($body, 'code');

        return new Transaction(
            $transactionId,
            $type,
            $status,
            message: $this->errorOf($response),
            httpStatus: $response->status(),
            errorCode: is_numeric($code) ? (int) $code : null,
            raw: $body,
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

    private function resolveCountry(Country|string $country): Country
    {
        if ($country instanceof Country) {
            return $country;
        }

        return Country::tryFrom(strtolower($country))
            ?? throw new InvalidRequestException("Unsupported country '{$country}'.");
    }

    private function currencyFor(?string $currency): string
    {
        return $currency ?? $this->currency ?? $this->country->currency();
    }

    private function assertMsisdn(string $msisdn): void
    {
        if (! preg_match(self::MSISDN, $msisdn)) {
            throw new InvalidRequestException('Invalid msisdn: digits only, without "+" or spaces.');
        }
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
