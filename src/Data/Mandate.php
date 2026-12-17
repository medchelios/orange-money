<?php

namespace Tmoh\OrangeMoney\Data;

final readonly class Mandate
{
    /**
     * @param  array<string, mixed>|null  $raw
     */
    public function __construct(
        public bool $successful,
        public string $mandateId,
        public ?string $referenceId = null,
        public ?string $status = null,
        public ?string $currency = null,
        public ?string $validUntil = null,
        public ?string $message = null,
        public ?array $raw = null,
    ) {}
}
