<?php

namespace App\Http\Controllers;

use App\Models\CreditOrder;
use App\Services\CreditOrderService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class MidtransWebhookController extends Controller
{
    public function __construct(
        private readonly CreditOrderService $orders,
    ) {}

    public function __invoke(Request $request): JsonResponse
    {
        $payload = $request->all();

        if (! $this->orders->verifyMidtransSignature($payload)) {
            return response()->json(['message' => 'Invalid signature.'], 403);
        }

        $order = CreditOrder::query()
            ->where('order_code', (string) ($payload['order_id'] ?? ''))
            ->first();

        if ($order === null) {
            return response()->json(['message' => 'Order not found.'], 404);
        }

        $txStatus = (string) ($payload['transaction_status'] ?? '');
        $fraudStatus = (string) ($payload['fraud_status'] ?? 'accept');

        if ($txStatus === 'settlement' || ($txStatus === 'capture' && $fraudStatus !== 'challenge')) {
            $this->orders->fulfill($order, gatewayPayload: $payload, ipAddress: $request->ip());
        } elseif (in_array($txStatus, ['cancel', 'deny'], true)) {
            if ($order->status === 'pending') {
                $order->update(['status' => 'cancelled', 'gateway_payload' => $payload]);
            }
        } elseif ($txStatus === 'expire') {
            if ($order->status === 'pending') {
                $order->update(['status' => 'expired', 'gateway_payload' => $payload]);
            }
        }

        return response()->json(['status' => 'ok']);
    }
}
