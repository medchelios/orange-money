<?php

namespace Tmoh\OrangeMoney\Enums;

enum TransactionStatus: string
{
    case Success = 'SUCCESS';
    case Pending = 'PENDING';
    case Failed = 'FAILED';

    /** The status lookup answered 404: Orange never registered the transaction. */
    case NotFound = 'NOT_FOUND';

    /**
     * Orange may or may not have processed the request (network cut, 5xx,
     * unreadable answer). Never treat it as a failure: query the status.
     */
    case Unknown = 'UNKNOWN';

    public static function fromOrange(?string $status): self
    {
        return match (strtoupper(trim((string) $status))) {
            'SUCCESS' => self::Success,
            'PENDING' => self::Pending,
            'FAILED', 'EXPIRED' => self::Failed,
            default => self::Unknown,
        };
    }

    public function isFinal(): bool
    {
        return in_array($this, [self::Success, self::Failed, self::NotFound], true);
    }
}
