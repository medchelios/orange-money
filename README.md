# Orange Money Business API for Laravel

[![Latest Version on Packagist](https://img.shields.io/packagist/v/tmoh/orange-money.svg)](https://packagist.org/packages/tmoh/orange-money)
[![Total Downloads](https://img.shields.io/packagist/dt/tmoh/orange-money.svg)](https://packagist.org/packages/tmoh/orange-money)
[![Monthly Downloads](https://img.shields.io/packagist/dm/tmoh/orange-money.svg)](https://packagist.org/packages/tmoh/orange-money)
[![PHP Version](https://img.shields.io/packagist/dependency-v/tmoh/orange-money/php.svg)](https://packagist.org/packages/tmoh/orange-money)
[![License](https://img.shields.io/packagist/l/tmoh/orange-money.svg)](LICENSE)

Laravel package for the [Orange Money Business API](https://developer.orange.com/apis/orange-money-business-api):
debit, credit, withdraw, direct debit mandates, transaction status and notification callbacks,
in the 13 countries served by the API and its sandbox.

> Unofficial package, not affiliated with or endorsed by Orange.

Requires PHP 8.2+ and Laravel 12 or 13.

## Installation

```bash
composer require tmoh/orange-money:^0.1
php artisan vendor:publish --provider="Tmoh\OrangeMoney\OrangeMoneyServiceProvider" --tag=config
```

```env
ORANGE_MONEY_B2B_CLIENT_ID=
ORANGE_MONEY_B2B_CLIENT_SECRET=
ORANGE_MONEY_COUNTRY=gn          # sx for the sandbox
ORANGE_MONEY_CALLBACK_ENABLED=true
ORANGE_MONEY_CALLBACK_PATH=orange-money
ORANGE_MONEY_B2B_AUTH_HEADER=    # see "Subscribing" below
```

## Subscribing

1. You need an `OMContractRef`, given by your Orange contact, and an app on [developer.orange.com](https://developer.orange.com/).
2. Run `php artisan orange-money:credentials` and put the header in your `.env`.
3. Deploy: the callback server must be public over HTTPS (port 443 or 8443). Orange asks for TLS 1.3.
4. Add the "Orange Money Business API" to your app, with that header and the callback URL
   `https://your-domain/orange-money` (**without** `/notifications`). Orange checks the URL at once.

The callback URL and header cannot be changed afterwards without subscribing again.

## Charging a customer

Save your transaction **before** calling Orange, with a `transactionId` you never reuse (a UUID).

```php
use Tmoh\OrangeMoney\Facades\OrangeMoney;
use Tmoh\OrangeMoney\Support\GuineaMsisdn;

$transaction = OrangeMoney::debit(GuineaMsisdn::normalize('+224 622 12 34 56'), 5000, $payment->uuid);

match (true) {
    $transaction->successful() => $payment->markPaid($transaction->txnId),
    $transaction->failed() => $payment->markFailed($transaction->message),
    default => CheckPayment::dispatch($payment)->delay(now()->addMinutes(5)), // pending or unknown
};
```

The number is digits only; the customer has 5 minutes to enter their PIN.

### Outcomes

| Status | Meaning | What to do |
| --- | --- | --- |
| `Success` | Money moved | Deliver |
| `Failed` | Orange refused | Mark as failed |
| `NotFound` | Status lookup: Orange never registered it | Failed; retry with a **new** `transactionId` |
| `Pending` | Waiting for the customer | Wait for the notification, or check after 5 minutes |
| `Unknown` | Network cut, 5xx, 408, 409, unreadable answer | **Never treat as failed.** Check the status |

`failed()` is true for `Failed` and `NotFound`.

```php
use Tmoh\OrangeMoney\Enums\TransactionType;

OrangeMoney::transactionStatus($payment->uuid, TransactionType::Debit);
```

Leave some time before checking an unknown transaction, so that Orange is done registering it.

Orange's documentation treats any 4xx or 5xx as "not created". This package is stricter for 5xx,
408 and 409: a gateway error must never lead you to charge a customer twice.

## Other operations

```php
OrangeMoney::credit('622123456', 5000, $id);     // send money
OrangeMoney::withdraw('622123456', 5000, $id);
OrangeMoney::initMandate('622123456', 'MANDATE-1', '2027-12-31', 'customer-42');
OrangeMoney::mandateStatus('MANDATE-1');
OrangeMoney::directDebit('MANDATE-1', 5000, $id);
```

## Countries

```php
use Tmoh\OrangeMoney\Enums\Country;

OrangeMoney::country(Country::Senegal)->debit($msisdn, 5000, $id); // XOF
OrangeMoney::country('cd')->debit($msisdn, 10, $id, 'USD');
```

Each country has a default currency (`Country::currency()`). Some only accept whole amounts.
In the sandbox (`sx`, currency `OUV`) amounts are integers and Orange gives you the test numbers.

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

Refused operations carry `errorCode`, `message` and `httpStatus`:

| Code | Meaning |
| --- | --- |
| 10 | Subscription not active yet |
| 23 | Missing or invalid field |
| 30 | Technical error: amount or currency not valid for the country |
| 51 | Contract not linked to your application |
| 70 | Service not included in your contract |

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
