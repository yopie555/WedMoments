<?php

namespace Tests\Feature\SaaS;

use App\Enums\EventStatus;
use App\Enums\PlanCode;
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

    public function test_owner_can_upgrade_plan_and_unlock_higher_event_limits(): void
    {
        $owner = User::factory()->create();
        $tenant = app(TenantProvisioningService::class)->createForOwner($owner, 'Growth Studio', PlanCode::Starter);

        $this->actingAs($owner)->post('/events', ['title' => 'Event 1', 'timezone' => 'Asia/Jakarta'])->assertRedirect();
        $this->actingAs($owner)->post('/events', ['title' => 'Event 2', 'timezone' => 'Asia/Jakarta'])->assertSessionHasErrors('title');

        $this->actingAs($owner)
            ->post("/tenants/{$tenant->getKey()}/billing/plan", ['plan_code' => PlanCode::Business->value])
            ->assertRedirect();

        $this->actingAs($owner)->post('/events', ['title' => 'Event 2', 'timezone' => 'Asia/Jakarta'])->assertRedirect();
        $this->assertSame(2, $tenant->events()->count());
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
}
