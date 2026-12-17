# Orange Money B2B for Laravel

Laravel package for the Orange Money B2B partner API (Guinea and sandbox): credit, debit, withdraw,
direct debit mandates, transaction status and notification callbacks.

> Unofficial package, not affiliated with Orange.

## Installation

```bash
composer require tmoh/orange-money
php artisan vendor:publish --provider="Tmoh\OrangeMoney\OrangeMoneyServiceProvider" --tag=config
```

```env
ORANGE_MONEY_B2B_CLIENT_ID=
ORANGE_MONEY_B2B_CLIENT_SECRET=
ORANGE_MONEY_COUNTRY=gn          # sx for the sandbox
ORANGE_MONEY_CURRENCY=GNF        # OUV for the sandbox
ORANGE_MONEY_CALLBACK_ENABLED=true
ORANGE_MONEY_CALLBACK_PATH=orange-money
ORANGE_MONEY_B2B_AUTH_HEADER=    # php artisan orange-money:credentials
```

## Charging a customer

Save your transaction **before** calling Orange, with a `transactionId` you never reuse.

```php
use Tmoh\OrangeMoney\Facades\OrangeMoney;
use Tmoh\OrangeMoney\Support\Msisdn;

$transaction = OrangeMoney::debit(Msisdn::normalize('+224 622 12 34 56'), 5000, $payment->uuid);

match (true) {
    $transaction->successful() => $payment->markPaid($transaction->txnId),
    $transaction->failed() => $payment->markFailed($transaction->message),
    default => CheckPayment::dispatch($payment)->delay(30), // pending or unknown
};
```

### The four outcomes

| Status | Meaning | What to do |
| --- | --- | --- |
| `Success` | Money moved | Deliver |
| `Failed` | Orange refused | Mark as failed |
| `Pending` | Waiting for the customer | Wait for the notification or poll |
| `Unknown` | Network cut, 5xx, 408, 409, unreadable answer | **Never treat as failed.** Check the status |

```php
use Tmoh\OrangeMoney\Enums\TransactionType;

OrangeMoney::transactionStatus($payment->uuid, TransactionType::Debit);
```

Do not resend an operation whose outcome is unknown: check its status first.

## Other operations

```php
OrangeMoney::credit('622123456', 5000, $id);     // send money
OrangeMoney::withdraw('622123456', 5000, $id);
OrangeMoney::initMandate('622123456', 'MANDATE-1', '2027-12-31', 'customer-42');
OrangeMoney::mandateStatus('MANDATE-1');
OrangeMoney::directDebit('MANDATE-1', 5000, $id);
OrangeMoney::country('sx')->debit('622123456', 100, $id, 'OUV'); // sandbox
```

## Notifications

With `ORANGE_MONEY_CALLBACK_ENABLED=true` the package registers, under the callback path:

- `POST /notifications`
- `POST /mandates/activation/notifications`
- `POST /orangeMoneyProvTest` (subscription check)

Give Orange `https://your-domain/orange-money` as callback URL, and listen to the events:

```php
use Tmoh\OrangeMoney\Events\TransactionNotificationReceived;

Event::listen(function (TransactionNotificationReceived $event): void {
    $notification = $event->notification; // transactionId, status, txnId, amount...
});
```

Orange counts any non-200 answer as a failed delivery: queue the slow work. A notification is only
protected by a static header, so confirm with `transactionStatus()` before delivering anything of value,
and make your listener idempotent.

## Errors

| Exception | Meaning |
| --- | --- |
| `InvalidRequestException` | Bad input or missing configuration, nothing was sent |
| `AuthenticationException` | No usable token, no money moved |
| `TooManyRequestsException` | Throttled (429), no money moved |

## Development

```bash
composer install
composer check   # pint, phpstan, pest
```

## License

MIT
