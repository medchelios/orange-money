<?php

use Illuminate\Support\Facades\Event;
use Tmoh\OrangeMoney\Enums\TransactionStatus;
use Tmoh\OrangeMoney\Events\MandateNotificationReceived;
use Tmoh\OrangeMoney\Events\TransactionNotificationReceived;
use Tmoh\OrangeMoney\Support\GuineaMsisdn;

$headers = ['Authorization' => 'Basic expected'];

it('passes the three subscription checks', function () use ($headers) {
    $this->postJson('/orange-money/orangeMoneyProvTest')->assertUnauthorized();
    $this->postJson('/orange-money/orangeMoneyProvTest', [], ['Authorization' => 'Basic wrong'])->assertUnauthorized();
    $this->postJson('/orange-money/orangeMoneyProvTest', [], $headers)->assertOk();
});

it('dispatches an event for a notification', function () use ($headers) {
    Event::fake();

    $this->postJson('/orange-money/notifications', [
        'status' => 'SUCCESS',
        'transactionData' => ['transactionId' => 'tx-1', 'txnId' => 'MP1', 'amount' => 5000],
    ], $headers)->assertOk();

    Event::assertDispatched(
        TransactionNotificationReceived::class,
        fn ($event) => $event->notification->transactionId === 'tx-1'
            && $event->notification->status === TransactionStatus::Success
            && $event->notification->amount === 5000.0,
    );
});

it('dispatches nothing without the right header or a transaction id', function () use ($headers) {
    Event::fake();

    $this->postJson('/orange-money/notifications', ['status' => 'SUCCESS'])->assertUnauthorized();
    $this->postJson('/orange-money/notifications', ['status' => 'SUCCESS'], $headers)->assertBadRequest();

    Event::assertNotDispatched(TransactionNotificationReceived::class);
});

it('dispatches a mandate notification', function () use ($headers) {
    Event::fake();

    $this->postJson('/orange-money/notifications', ['mandateId' => 'M-1', 'status' => 'active'], $headers)->assertOk();

    Event::assertDispatched(MandateNotificationReceived::class);
});

it('normalizes and masks Guinean numbers', function () {
    expect(GuineaMsisdn::normalize('+224 622 12 34 56'))->toBe('622123456')
        ->and(GuineaMsisdn::normalize('00224622123456'))->toBe('622123456')
        ->and(GuineaMsisdn::normalize('12345'))->toBeNull()
        ->and(GuineaMsisdn::mask('622123456'))->toBe('622****56');
});
