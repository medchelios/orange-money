<?php

namespace Tmoh\OrangeMoney\Data;

use Tmoh\OrangeMoney\Enums\TransactionStatus;

final readonly class Notification
{
    /**
     * @param  array<string, mixed>  $raw
     */
    public function __construct(
        public string $transactionId,
        public TransactionStatus $status,
        public ?string $txnId,
        public ?string $type,
        public ?float $amount,
        public ?string $currency,
        public ?string $peerId,
        public ?string $message,
        public ?string $country,
        public array $raw,
    ) {}

    /**
     * @param  array<string, mixed>  $payload
     */
    public static function fromPayload(array $payload): ?self
    {
        $data = is_array($payload['transactionData'] ?? null) ? $payload['transactionData'] : [];
        $transactionId = self::text($data['transactionId'] ?? null);

        if ($transactionId === null) {
            return null;
        }

        $amount = $data['amount'] ?? null;

        return new self(
            $transactionId,
            TransactionStatus::fromOrange(self::text($payload['status'] ?? null)),
            self::text($data['txnId'] ?? null),
            self::text($data['type'] ?? null),
            is_numeric($amount) ? (float) $amount : null,
            self::text($data['currency'] ?? null),
            self::text($data['peerId'] ?? null),
            self::text($payload['message'] ?? null),
            self::text($data['country'] ?? null),
            $payload,
        );
    }

    private static function text(mixed $value): ?string
    {
        return is_scalar($value) && (string) $value !== '' ? (string) $value : null;
    }
}
