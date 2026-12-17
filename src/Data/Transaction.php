<?php

namespace Tmoh\OrangeMoney\Data;

use Tmoh\OrangeMoney\Enums\TransactionStatus;
use Tmoh\OrangeMoney\Enums\TransactionType;

final readonly class Transaction
{
    /**
     * @param  array<string, mixed>|null  $raw
     */
    public function __construct(
        public string $transactionId,
        public TransactionType $type,
        public TransactionStatus $status,
        public ?string $txnId = null,
        public ?string $message = null,
        public ?int $httpStatus = null,
        public ?array $raw = null,
    ) {}

    public function successful(): bool
    {
        return $this->status === TransactionStatus::Success;
    }

    public function failed(): bool
    {
        return $this->status === TransactionStatus::Failed;
    }

    /** True while the outcome is not known yet (pending or unknown). */
    public function needsStatusCheck(): bool
    {
        return ! $this->status->isFinal();
    }
}
