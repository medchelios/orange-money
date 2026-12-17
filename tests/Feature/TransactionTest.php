<?php

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tmoh\OrangeMoney\Enums\Country;
use Tmoh\OrangeMoney\Enums\TransactionStatus;
use Tmoh\OrangeMoney\Enums\TransactionType;
use Tmoh\OrangeMoney\Exceptions\AuthenticationException;
use Tmoh\OrangeMoney\Exceptions\InvalidRequestException;
use Tmoh\OrangeMoney\Exceptions\TooManyRequestsException;
use Tmoh\OrangeMoney\Facades\OrangeMoney;

function fakeOrange(mixed $response): void
{
    Http::fake([
        '*/oauth/v3/token' => Http::response(['access_token' => 'token', 'expires_in' => 3600]),
        '*/om_partner_api/*' => $response,
    ]);
}

it('sends a debit and reports it as pending', function () {
    fakeOrange(Http::response(['status' => 'PENDING']));

    $transaction = OrangeMoney::debit('622000000', 5000, 'tx-1');

    expect($transaction->status)->toBe(TransactionStatus::Pending)
        ->and($transaction->needsStatusCheck())->toBeTrue();

    Http::assertSent(fn (Request $request) => str_ends_with($request->url(), '/om_partner_api/v1/gn/debit')
        && $request->hasHeader('Authorization', 'Bearer token')
        && $request['amount'] === 5000
        && $request['currency'] === 'GNF'
        && $request['transactionId'] === 'tx-1');
});

it('reads the Orange transaction number on success', function () {
    fakeOrange(Http::response(['status' => 'SUCCESS', 'transactionData' => ['txnId' => 'MP123']]));

    $transaction = OrangeMoney::credit('622000000', 5000, 'tx-1');

    expect($transaction->successful())->toBeTrue()->and($transaction->txnId)->toBe('MP123');
});

it('only reports a failure when Orange clearly refused', function (int $httpStatus, TransactionStatus $expected) {
    fakeOrange(Http::response(['message' => 'nope'], $httpStatus));

    expect(OrangeMoney::debit('622000000', 5000, 'tx-1')->status)->toBe($expected);
})->with([
    'bad request' => [400, TransactionStatus::Failed],
    'forbidden' => [403, TransactionStatus::Failed],
    'timeout' => [408, TransactionStatus::Unknown],
    'duplicate' => [409, TransactionStatus::Unknown],
    'not found' => [404, TransactionStatus::Failed],
    'server error' => [500, TransactionStatus::Unknown],
    'gateway timeout' => [504, TransactionStatus::Unknown],
]);

it('never turns a lost connection into a failed payment', function () {
    fakeOrange(fn () => throw new ConnectionException('cut'));

    $transaction = OrangeMoney::debit('622000000', 5000, 'tx-1');

    expect($transaction->status)->toBe(TransactionStatus::Unknown)
        ->and($transaction->failed())->toBeFalse();
});

it('keeps the outcome unknown when the status cannot be read', function () {
    fakeOrange(Http::response([], 500));

    expect(OrangeMoney::transactionStatus('tx-1', TransactionType::Debit)->status)->toBe(TransactionStatus::Unknown);
});

it('knows a transaction was never registered when the lookup says 404', function () {
    fakeOrange(Http::response([], 404));

    $transaction = OrangeMoney::transactionStatus('tx-1', TransactionType::Debit);

    expect($transaction->status)->toBe(TransactionStatus::NotFound)
        ->and($transaction->failed())->toBeTrue();
});

it('exposes the Orange error code', function () {
    fakeOrange(Http::response(['code' => 51, 'message' => 'Forbidden requester'], 403));

    expect(OrangeMoney::debit('622000000', 5000, 'tx-1')->errorCode)->toBe(51);
});

it('serves every country with its own currency', function (Country $country) {
    fakeOrange(Http::response(['status' => 'PENDING'], 202));

    OrangeMoney::country($country)->debit('622000000', 100, 'tx-1');

    Http::assertSent(fn (Request $request) => str_contains($request->url(), "/v1/{$country->value}/debit")
        && $request['currency'] === $country->currency());
})->with(Country::cases());

it('refuses a bad request before calling Orange', function (Closure $call) {
    Http::fake();

    expect($call)->toThrow(InvalidRequestException::class);

    Http::assertNothingSent();
})->with([
    'no amount' => [fn () => OrangeMoney::debit('622000000', 0, 'tx-1')],
    'no transaction id' => [fn () => OrangeMoney::debit('622000000', 100, '')],
    'formatted number' => [fn () => OrangeMoney::debit('+224 622 00 00 00', 100, 'tx-1')],
    'bad country' => [fn () => OrangeMoney::country('fr')],
]);

it('renews an expired token once', function () {
    Http::fake([
        '*/oauth/v3/token' => Http::sequence()->push(['access_token' => 'old'])->push(['access_token' => 'new']),
        '*/om_partner_api/*' => Http::sequence()->push([], 401)->push(['status' => 'SUCCESS']),
    ]);

    expect(OrangeMoney::debit('622000000', 100, 'tx-1')->successful())->toBeTrue();

    Http::assertSentCount(4);
});

it('throws when no token can be obtained', function () {
    Http::fake(['*' => Http::response([], 401)]);

    OrangeMoney::debit('622000000', 100, 'tx-1');
})->throws(AuthenticationException::class);

it('reports throttling apart from a refusal', function () {
    fakeOrange(Http::response([], 429));

    OrangeMoney::debit('622000000', 100, 'tx-1');
})->throws(TooManyRequestsException::class);

it('lets the currency be chosen', function () {
    fakeOrange(Http::response(['status' => 'PENDING'], 202));

    OrangeMoney::country('cd')->debit('622000000', 100, 'tx-1', 'USD');

    Http::assertSent(fn (Request $request) => ($request['currency'] ?? null) === 'USD');
});
