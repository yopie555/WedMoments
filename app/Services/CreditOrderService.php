<?php

namespace App\Services;

use App\Models\CreditOrder;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Handles pay-per-event credit package orders, Midtrans Snap checkout, and idempotent fulfillment.
 */
class CreditOrderService
{
    public function __construct(
        private readonly EventCreditService $credits,
        private readonly AuditLogService $auditLogs,
    ) {}

    /**
     * @return array<int, array{code: string, name: string, credits: int, amount_idr: int, badge: string}>
     */
    public function bundles(): array
    {
        return [
            [
                'code' => 'event_1',
                'name' => 'Single Event Credit',
                'credits' => 1,
                'amount_idr' => 200000,
                'badge' => 'Standard',
            ],
            [
                'code' => 'event_5',
                'name' => 'WO Bundle (5 Events)',
                'credits' => 5,
                'amount_idr' => 850000,
                'badge' => 'Save 15%',
            ],
            [
                'code' => 'event_10',
                'name' => 'WO Studio Pack (10 Events)',
                'credits' => 10,
                'amount_idr' => 1500000,
                'badge' => 'Best Value',
            ],
        ];
    }

    public function gatewayConfigured(): bool
    {
        return filled(config('services.midtrans.server_key'));
    }

    public function createOrder(
        Tenant $tenant,
        User $user,
        string $bundleCode,
        ?string $note = null,
        ?string $ipAddress = null,
    ): CreditOrder {
        $bundle = collect($this->bundles())->firstWhere('code', $bundleCode);
        if ($bundle === null) {
            throw ValidationException::withMessages([
                'bundle_code' => 'Selected credit package is invalid.',
            ]);
        }

        $orderCode = 'WM-'.$tenant->getKey().'-'.strtoupper(Str::random(8));
        $snapToken = null;
        $snapRedirectUrl = null;
        $gatewayPayload = null;
        $paymentMethod = 'manual_transfer';

        $serverKey = (string) config('services.midtrans.server_key', '');
        if ($serverKey !== '') {
            $snapUrl = config('services.midtrans.is_production')
                ? 'https://app.midtrans.com/snap/v1/transactions'
                : 'https://app.sandbox.midtrans.com/snap/v1/transactions';

            try {
                $response = Http::withBasicAuth($serverKey, '')
                    ->acceptJson()
                    ->timeout(10)
                    ->post($snapUrl, [
                        'transaction_details' => [
                            'order_id' => $orderCode,
                            'gross_amount' => $bundle['amount_idr'],
                        ],
                        'item_details' => [
                            [
                                'id' => $bundle['code'],
                                'price' => $bundle['amount_idr'],
                                'quantity' => 1,
                                'name' => "WedMoments {$bundle['name']}",
                            ],
                        ],
                        'customer_details' => [
                            'first_name' => $user->name,
                            'email' => $user->email,
                        ],
                    ]);

                if ($response->successful()) {
                    $json = $response->json();
                    $snapToken = $json['token'] ?? null;
                    $snapRedirectUrl = $json['redirect_url'] ?? null;
                    $gatewayPayload = $json;
                    $paymentMethod = 'midtrans';
                }
            } catch (\Throwable) {
                // Fall back cleanly to manual confirmation when gateway is unreachable
            }
        }

        $order = CreditOrder::query()->create([
            'order_code' => $orderCode,
            'tenant_id' => $tenant->getKey(),
            'user_id' => $user->getKey(),
            'credits' => $bundle['credits'],
            'amount_idr' => $bundle['amount_idr'],
            'status' => 'pending',
            'payment_method' => $paymentMethod,
            'snap_token' => $snapToken,
            'snap_redirect_url' => $snapRedirectUrl,
            'gateway_payload' => $gatewayPayload,
            'note' => filled($note) ? trim((string) $note) : $bundle['name'],
        ]);

        $this->auditLogs->record(
            action: 'credit_order.created',
            actor: $user,
            tenant: $tenant,
            subject: $order,
            metadata: [
                'order_code' => $order->order_code,
                'credits' => $order->credits,
                'amount_idr' => $order->amount_idr,
                'payment_method' => $order->payment_method,
            ],
            ipAddress: $ipAddress,
        );

        return $order;
    }

    /**
     * @param  array<string, mixed>  $gatewayPayload
     */
    public function fulfill(
        CreditOrder $order,
        ?User $actor = null,
        array $gatewayPayload = [],
        ?string $ipAddress = null,
    ): CreditOrder {
        return DB::transaction(function () use ($order, $actor, $gatewayPayload, $ipAddress): CreditOrder {
            $locked = CreditOrder::query()->whereKey($order->getKey())->lockForUpdate()->firstOrFail();

            if ($locked->status === 'paid') {
                return $locked;
            }

            if ($locked->status !== 'pending') {
                throw ValidationException::withMessages([
                    'order' => 'Only pending orders can be marked as paid.',
                ]);
            }

            $locked->update([
                'status' => 'paid',
                'paid_at' => now(),
                'confirmed_by' => $actor?->getKey(),
                'gateway_payload' => $gatewayPayload !== [] ? $gatewayPayload : $locked->gateway_payload,
            ]);

            $tenant = Tenant::query()->findOrFail($locked->tenant_id);
            $this->credits->adjust(
                tenant: $tenant,
                delta: $locked->credits,
                type: 'topup',
                actor: $actor ?? $locked->user,
                amountIdr: $locked->amount_idr,
                note: "Order {$locked->order_code} ({$locked->note})",
                ipAddress: $ipAddress,
            );

            $this->auditLogs->record(
                action: 'credit_order.paid',
                actor: $actor,
                tenant: $tenant,
                subject: $locked,
                metadata: [
                    'order_code' => $locked->order_code,
                    'credits' => $locked->credits,
                    'amount_idr' => $locked->amount_idr,
                ],
                ipAddress: $ipAddress,
            );

            return $locked->fresh();
        });
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public function verifyMidtransSignature(array $payload): bool
    {
        $serverKey = (string) config('services.midtrans.server_key', '');
        if ($serverKey === '') {
            return false;
        }

        $orderId = (string) ($payload['order_id'] ?? '');
        $statusCode = (string) ($payload['status_code'] ?? '');
        $grossAmount = (string) ($payload['gross_amount'] ?? '');
        $signature = (string) ($payload['signature_key'] ?? '');

        if ($orderId === '' || $statusCode === '' || $grossAmount === '' || $signature === '') {
            return false;
        }

        $expected = hash('sha512', $orderId.$statusCode.$grossAmount.$serverKey);

        return hash_equals($expected, $signature);
    }
}
