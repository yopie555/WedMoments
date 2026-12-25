<?php

namespace Tests\Feature\SaaS;

use App\Enums\EventStatus;
use App\Enums\PlanCode;
use App\Models\CreditOrder;
use App\Models\PartnerInvitation;
use App\Models\User;
use App\Services\EventService;
use App\Services\GuestSessionService;
use App\Services\TenantProvisioningService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PlanAndAdminTest extends TestCase
{
    use RefreshDatabase;

    public function test_billing_plan_changes_require_super_admin_and_owner_can_top_up_event_credits(): void
    {
        $owner = User::factory()->create();
        $tenant = app(TenantProvisioningService::class)->createForOwner($owner, 'Growth Studio', PlanCode::Starter, initialCredits: 0);
        $admin = User::factory()->superAdmin()->create();

        // WO owner cannot self-upgrade for free
        $this->actingAs($owner)
            ->post("/tenants/{$tenant->getKey()}/billing/plan", ['plan_code' => PlanCode::Enterprise->value])
            ->assertForbidden();

        // WO owner cannot activate an event with 0 credits
        $this->actingAs($owner)->post('/events', [
            'title' => 'Blocked Event',
            'timezone' => 'Asia/Jakarta',
            'status' => EventStatus::Active->value,
        ])->assertSessionHasErrors('status');

        // Non-super-admin cannot grant credits
        $this->actingAs($owner)
            ->post("/admin/tenants/{$tenant->getKey()}/credits", ['delta' => 5])
            ->assertForbidden();

        // Super admin grants +2 paid event credits and upgrades tier
        $this->actingAs($admin)
            ->post("/admin/tenants/{$tenant->getKey()}/credits", [
                'delta' => 2,
                'amount_idr' => 500000,
                'note' => 'Transfer BCA 2 Event',
            ])
            ->assertRedirect();

        $this->assertSame(2, $tenant->fresh()->event_credits);

        $this->actingAs($admin)
            ->post("/tenants/{$tenant->getKey()}/billing/plan", ['plan_code' => PlanCode::Business->value])
            ->assertRedirect();

        $this->assertSame(PlanCode::Business, $tenant->fresh()->activeSubscription?->plan_code);

        // Now WO can activate 2 events and 3rd fails
        $this->actingAs($owner)->post('/events', ['title' => 'Event 1', 'timezone' => 'Asia/Jakarta', 'status' => EventStatus::Active->value])->assertRedirect();
        $this->actingAs($owner)->post('/events', ['title' => 'Event 2', 'timezone' => 'Asia/Jakarta', 'status' => EventStatus::Active->value])->assertRedirect();
        $this->actingAs($owner)->post('/events', ['title' => 'Event 3', 'timezone' => 'Asia/Jakarta', 'status' => EventStatus::Active->value])->assertSessionHasErrors('status');

        $this->assertSame(0, $tenant->fresh()->event_credits);
    }

    public function test_tenant_storage_quota_blocks_excess_uploads_without_consuming_guest_quota(): void
    {
        Storage::fake('local');

        $owner = User::factory()->create();
        $tenant = app(TenantProvisioningService::class)->createForOwner($owner, 'Tight Quota Studio', PlanCode::Starter);
        $tenant->activeSubscription()->update(['max_storage_mb' => 0]);

        $event = app(EventService::class)->create($tenant, $owner, [
            'title' => 'Storage Cap Event',
            'slug' => 'storage-cap',
            'status' => EventStatus::Active->value,
        ]);

        $start = $this->postJson("/e/{$event->slug}/sessions", ['guest_name' => 'Lia', 'consent' => true])->assertCreated();
        $token = $start->getCookie(app(GuestSessionService::class)->cookieNameForEvent($event))->getValue();

        $this->withHeader('X-Guest-Session-Token', $token)
            ->postJson("/e/{$event->slug}/uploads", [
                'photo' => UploadedFile::fake()->image('over.jpg', 300, 300),
                'idempotency_key' => 'over-1',
            ])
            ->assertUnprocessable();

        $this->assertSame(0, $event->guestSessions()->firstOrFail()->photo_count);
    }

    public function test_super_admin_can_suspend_tenant_and_change_plan(): void
    {
        $owner = User::factory()->create();
        $tenant = app(TenantProvisioningService::class)->createForOwner($owner, 'Managed Studio', PlanCode::Starter);
        $admin = User::factory()->superAdmin()->create();

        $this->actingAs($owner)
            ->patch("/admin/tenants/{$tenant->getKey()}/status", ['status' => 'suspended'])
            ->assertForbidden();

        $this->actingAs($admin)
            ->patch("/admin/tenants/{$tenant->getKey()}/status", ['status' => 'suspended'])
            ->assertRedirect();

        $this->assertSame('suspended', $tenant->fresh()->status);

        $this->actingAs($admin)
            ->patch("/admin/tenants/{$tenant->getKey()}/plan", ['plan_code' => PlanCode::Enterprise->value])
            ->assertRedirect();

        $this->assertSame(PlanCode::Enterprise, $tenant->fresh()->activeSubscription?->plan_code);
    }

    public function test_super_admin_can_create_and_revoke_wo_invitations_and_provision_partners(): void
    {
        $regularUser = User::factory()->create();
        $admin = User::factory()->superAdmin()->create();

        $this->actingAs($regularUser)
            ->post('/admin/invitations', ['plan_code' => PlanCode::Premium->value])
            ->assertForbidden();

        $this->actingAs($admin)
            ->post('/admin/invitations', [
                'label' => 'Mitra WO Jakarta',
                'workspace_name' => 'Aurora Wedding Planner',
                'email' => 'aurora@wo.test',
                'plan_code' => PlanCode::Premium->value,
                'expires_in_days' => 14,
            ])
            ->assertRedirect();

        $invitation = PartnerInvitation::query()->where('email', 'aurora@wo.test')->firstOrFail();
        $this->assertSame('active', $invitation->statusLabel());

        $this->actingAs($admin)
            ->patch("/admin/invitations/{$invitation->getKey()}/revoke")
            ->assertRedirect();

        $this->assertSame('revoked', $invitation->fresh()->statusLabel());

        $this->actingAs($admin)
            ->post('/admin/tenants', [
                'name' => 'Bima Planner',
                'workspace_name' => 'Bima Royal WO',
                'email' => 'bima@wo.test',
                'password' => 'PartnerPass123!',
                'plan_code' => PlanCode::Enterprise->value,
                'timezone' => 'Asia/Jakarta',
            ])
            ->assertRedirect();

        $partnerUser = User::query()->where('email', 'bima@wo.test')->firstOrFail();
        $partnerTenant = $partnerUser->ownedTenants()->firstOrFail();
        $this->assertSame('Bima Royal WO', $partnerTenant->name);
        $this->assertSame(PlanCode::Enterprise, $partnerTenant->activeSubscription?->plan_code);
    }

    public function test_super_admin_dashboard_displays_global_platform_summary_and_events(): void
    {
        $ownerJakarta = User::factory()->create(['name' => 'Owner Jakarta']);
        $tenantJakarta = app(TenantProvisioningService::class)->createForOwner($ownerJakarta, 'Studio Jakarta', PlanCode::Starter, initialCredits: 2, city: 'Jakarta');
        app(EventService::class)->create($tenantJakarta, $ownerJakarta, [
            'title' => 'Jakarta Wedding',
            'city' => 'Jakarta',
            'timezone' => 'Asia/Jakarta',
            'status' => EventStatus::Active->value,
        ]);

        $ownerBandung = User::factory()->create(['name' => 'Owner Bandung']);
        $tenantBandung = app(TenantProvisioningService::class)->createForOwner($ownerBandung, 'Studio Bandung', PlanCode::Premium, initialCredits: 3, city: 'Bandung');
        app(EventService::class)->create($tenantBandung, $ownerBandung, [
            'title' => 'Bandung Wedding',
            'city' => 'Bandung',
            'timezone' => 'Asia/Jakarta',
            'status' => EventStatus::Draft->value,
        ]);

        $admin = User::factory()->superAdmin()->create();

        // Unfiltered shows all
        $this->actingAs($admin)
            ->get('/dashboard')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Dashboard')
                ->where('platformSummary.total_tenants', 2)
                ->where('platformSummary.total_events', 2)
                ->where('platformSummary.active_events', 1)
                ->has('platformFilters.cities', 2)
                ->has('platformFilters.owners', 2)
            );

        // Filter by city = Bandung
        $this->actingAs($admin)
            ->get('/dashboard?city=bandung')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('platformSummary.total_tenants', 1)
                ->where('platformSummary.total_events', 1)
                ->where('platformSummary.active_events', 0)
                ->has('recentEvents', 1)
                ->where('recentEvents.0.title', 'Bandung Wedding')
            );

        // Filter by owner_id = ownerJakarta
        $this->actingAs($admin)
            ->get("/dashboard?owner_id={$ownerJakarta->getKey()}")
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('platformSummary.total_tenants', 1)
                ->where('platformSummary.total_events', 1)
                ->where('platformSummary.active_events', 1)
                ->has('recentEvents', 1)
                ->where('recentEvents.0.title', 'Jakarta Wedding')
            );
    }

    public function test_wo_can_create_credit_order_and_fulfill_via_admin_or_midtrans_webhook(): void
    {
        $owner = User::factory()->create();
        $tenant = app(TenantProvisioningService::class)->createForOwner($owner, 'Order WO Studio', PlanCode::Starter, initialCredits: 0);
        $admin = User::factory()->superAdmin()->create();

        // 1. WO orders 5-event bundle (manual mode) -> Admin confirms -> +5 credits
        $this->actingAs($owner)
            ->post("/tenants/{$tenant->getKey()}/billing/orders", ['bundle_code' => 'event_5'])
            ->assertRedirect();

        $manualOrder = CreditOrder::query()->where('tenant_id', $tenant->getKey())->firstOrFail();
        $this->assertSame('pending', $manualOrder->status);
        $this->assertSame(5, $manualOrder->credits);

        $this->actingAs($owner)
            ->post("/admin/credit-orders/{$manualOrder->getKey()}/confirm")
            ->assertForbidden();

        $this->actingAs($admin)
            ->post("/admin/credit-orders/{$manualOrder->getKey()}/confirm")
            ->assertRedirect();

        $this->assertSame('paid', $manualOrder->fresh()->status);
        $this->assertSame(5, $tenant->fresh()->event_credits);

        // 2. Midtrans signed webhook fulfills another order idempotently
        config(['services.midtrans.server_key' => 'test-midtrans-server-key']);

        $autoOrder = CreditOrder::query()->create([
            'order_code' => 'WM-TEST-AUTO-1',
            'tenant_id' => $tenant->getKey(),
            'user_id' => $owner->getKey(),
            'credits' => 1,
            'amount_idr' => 200000,
            'status' => 'pending',
            'payment_method' => 'midtrans',
            'note' => 'Single Event Credit',
        ]);

        $grossAmount = '200000.00';
        $statusCode = '200';
        $badSig = 'invalid-signature';

        $this->postJson('/webhooks/midtrans', [
            'order_id' => $autoOrder->order_code,
            'status_code' => $statusCode,
            'gross_amount' => $grossAmount,
            'transaction_status' => 'settlement',
            'signature_key' => $badSig,
        ])->assertForbidden();

        $validSig = hash('sha512', $autoOrder->order_code.$statusCode.$grossAmount.'test-midtrans-server-key');

        $this->postJson('/webhooks/midtrans', [
            'order_id' => $autoOrder->order_code,
            'status_code' => $statusCode,
            'gross_amount' => $grossAmount,
            'transaction_status' => 'settlement',
            'signature_key' => $validSig,
        ])->assertOk();

        // Duplicate webhook call stays idempotent
        $this->postJson('/webhooks/midtrans', [
            'order_id' => $autoOrder->order_code,
            'status_code' => $statusCode,
            'gross_amount' => $grossAmount,
            'transaction_status' => 'settlement',
            'signature_key' => $validSig,
        ])->assertOk();

        $this->assertSame('paid', $autoOrder->fresh()->status);
        $this->assertSame(6, $tenant->fresh()->event_credits);
    }

    public function test_super_admin_can_browse_all_owner_events_photos_and_switch_workspace(): void
    {
        Storage::fake('local');

        $owner = User::factory()->create();
        $tenant = app(TenantProvisioningService::class)->createForOwner($owner, 'Inspected Studio', PlanCode::Starter, initialCredits: 1);
        $event = app(EventService::class)->create($tenant, $owner, [
            'title' => 'Inspected Wedding',
            'slug' => 'inspected-wedding',
            'status' => EventStatus::Active->value,
        ]);

        $start = $this->postJson("/e/{$event->slug}/sessions", ['guest_name' => 'Tamu', 'consent' => true])->assertCreated();
        $token = $start->getCookie(app(GuestSessionService::class)->cookieNameForEvent($event))->getValue();
        $this->withHeader('X-Guest-Session-Token', $token)
            ->postJson("/e/{$event->slug}/uploads", [
                'photo' => UploadedFile::fake()->image('inspected.jpg', 400, 400),
                'idempotency_key' => 'insp-1',
            ])->assertCreated();

        $admin = User::factory()->superAdmin()->create();

        // Admin can browse /events across all tenants without selecting activeTenant first
        $this->actingAs($admin)
            ->get('/events')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Events/Index')
                ->where('isPlatformView', true)
                ->has('events.data', 1)
                ->where('events.data.0.title', 'Inspected Wedding')
                ->where('events.data.0.photos_count', 1)
            );

        // Admin can view the owner's moderation gallery & photos directly
        $this->actingAs($admin)
            ->get("/events/{$event->getKey()}/gallery")
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Events/Gallery')
                ->has('photos.data', 1)
            );

        // Admin can enter workspace and exit back to Platform Overview
        $this->actingAs($admin)
            ->post('/tenants/switch', ['tenant_id' => $tenant->getKey(), 'redirect_to' => 'events'])
            ->assertRedirect('/events');

        $this->actingAs($admin)
            ->post('/tenants/switch', ['tenant_id' => null])
            ->assertRedirect('/dashboard');
    }
}
