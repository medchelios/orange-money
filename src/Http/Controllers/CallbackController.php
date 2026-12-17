<?php

namespace Tmoh\OrangeMoney\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Tmoh\OrangeMoney\Data\Notification;
use Tmoh\OrangeMoney\Events\MandateNotificationReceived;
use Tmoh\OrangeMoney\Events\TransactionNotificationReceived;

class CallbackController
{
    /** Orange calls this to check the callback URL when subscribing. */
    public function provisioningTest(): JsonResponse
    {
        return response()->json(['status' => 'OK']);
    }

    public function transaction(Request $request): JsonResponse
    {
        if (! $request->isJson()) {
            return response()->json(['error' => 'Content-Type must be application/json'], 415);
        }

        /** @var array<string, mixed> $payload */
        $payload = $request->json()->all();

        if (($payload['action'] ?? null) === 'test') {
            return response()->json(['status' => 'ok']);
        }

        $notification = Notification::fromPayload($payload);

        if ($notification === null) {
            // Mandate activations carry a mandateId instead of a transactionId.
            if (isset($payload['mandateId']) || isset($payload['transactionData']['mandateId'])) {
                event(new MandateNotificationReceived($payload));

                return response()->json(['status' => 'ok']);
            }

            return response()->json(['error' => 'Missing transactionId'], 400);
        }

        event(new TransactionNotificationReceived($notification));

        return response()->json(['status' => 'ok']);
    }

    public function mandate(Request $request): JsonResponse
    {
        /** @var array<string, mixed> $payload */
        $payload = $request->json()->all();

        event(new MandateNotificationReceived($payload));

        return response()->json(['status' => 'ok']);
    }
}
