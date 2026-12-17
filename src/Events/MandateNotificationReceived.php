<?php

namespace Tmoh\OrangeMoney\Events;

final class MandateNotificationReceived
{
    /**
     * @param  array<string, mixed>  $payload
     */
    public function __construct(public readonly array $payload) {}
}
