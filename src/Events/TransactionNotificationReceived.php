<?php

namespace Tmoh\OrangeMoney\Events;

use Tmoh\OrangeMoney\Data\Notification;

final class TransactionNotificationReceived
{
    public function __construct(public readonly Notification $notification) {}
}
