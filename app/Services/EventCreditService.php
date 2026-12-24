<?php

namespace App\Services;

use App\Models\Event;
use App\Models\EventCreditTransaction;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Manages pay-per-event workspace credits and atomic charge/top-up ledger entries.
 */
class EventCreditService
{
    public function __construct(
        private readonly AuditLogService $auditLogs,
    ) {}

    public function adjust(
        Tenant $tenant,
        int $delta,
        string $type = 'topup',
        ?User $actor = null,
        ?Event $event = null,
        ?int $amountIdr = null,
        ?string $note = null,
        ?string $ipAddress = null,
    ): EventCreditTransaction {
        return DB::transaction(function () use ($tenant, $delta, $type, $actor, $event, $amountIdr, $note, $ipAddress): EventCreditTransaction {
            $locked = Tenant::query()->whereKey($tenant->getKey())->lockForUpdate()->firstOrFail();

            $newBalance = (int) $locked->event_credits + $delta;
            if ($newBalance < 0) {
                throw ValidationException::withMessages([
                    'delta' => 'Event credit balance cannot become negative.',
                ]);
            }

            $locked->update(['event_credits' => $newBalance]);

            $tx = EventCreditTransaction::query()->create([
                'tenant_id' => $locked->getKey(),
                'event_id' => $event?->getKey(),
                'actor_id' => $actor?->getKey(),
                'delta' => $delta,
                'balance_after' => $newBalance,
                'type' => $type,
                'amount_idr' => $amountIdr,
                'note' => $note,
            ]);

            $this->auditLogs->record(
                action: 'tenant.event_credits_adjusted',
                actor: $actor,
                tenant: $locked,
                subject: $event ?? $tx,
                metadata: [
                    'delta' => $delta,
                    'balance_after' => $newBalance,
                    'type' => $type,
                    'amount_idr' => $amountIdr,
                    'note' => $note,
                ],
                ipAddress: $ipAddress,
            );

            return $tx;
        });
    }

    public function consumeForEvent(Event $event, User $actor, ?string $ipAddress = null): void
    {
        if ($event->credit_consumed_at !== null) {
            return;
        }

        DB::transaction(function () use ($event, $actor, $ipAddress): void {
            $lockedEvent = Event::query()->whereKey($event->getKey())->lockForUpdate()->firstOrFail();
            if ($lockedEvent->credit_consumed_at !== null) {
                return;
            }

            $lockedTenant = Tenant::query()->whereKey($lockedEvent->tenant_id)->lockForUpdate()->firstOrFail();

            if ((int) $lockedTenant->event_credits < 1) {
                throw ValidationException::withMessages([
                    'status' => 'Insufficient Event Credits (0 remaining). Ask the WedMoments owner to top up your event credits before activating this event.',
                ]);
            }

            $newBalance = (int) $lockedTenant->event_credits - 1;
            $lockedTenant->update(['event_credits' => $newBalance]);
            $lockedEvent->update(['credit_consumed_at' => now()]);

            EventCreditTransaction::query()->create([
                'tenant_id' => $lockedTenant->getKey(),
                'event_id' => $lockedEvent->getKey(),
                'actor_id' => $actor->getKey(),
                'delta' => -1,
                'balance_after' => $newBalance,
                'type' => 'event_charge',
                'note' => "Activated event: {$lockedEvent->title}",
            ]);

            $this->auditLogs->record(
                action: 'event.credit_consumed',
                actor: $actor,
                tenant: $lockedTenant,
                subject: $lockedEvent,
                metadata: ['balance_after' => $newBalance],
                ipAddress: $ipAddress,
            );
        });
    }
}
